<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamLine;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamPace;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamSlowdown;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamStart;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamWatch;
use NightWorksIO\MutationGate\Adapter\Pest\Split\WatchedStream;
use NightWorksIO\MutationGate\Adapter\Process\LiveProcesses;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\ServedProjects;
use Symfony\Component\Process\Process;

afterEach(function (): void {
    Scratch::sweep();
});

/** A process of this PHP running this code, started, and once it forks, its child forked. */
function watchedProcess(string $code): Process
{
    $process = new Process([PHP_BINARY, '-r', $code]);
    $process->start();
    $forks = str_contains($code, 'pcntl_fork');
    ServedProjects::until(static fn(): bool => ! $forks || shell_exec(sprintf('pgrep -P %d', (int) $process->getPid())) !== null);

    return $process;
}

it('stops a stream whose parent passed its deadline, with what it started, and starts one in its place of the tests it had not ended but that one', function (): void {
    $directory = Scratch::directory();
    $results = sprintf('%s/results-1-0.jsonl', $directory);
    file_put_contents($results, StreamLine::parent('a', passed: true, seconds: 0.1));
    $stuck = watchedProcess('pcntl_fork(); sleep(60);');
    file_put_contents(sprintf('%s/live-%d', $directory, $stuck->getPid()), '{"t": "stuck", "d": 0, "s": 3.5}');
    $left = [];
    $slowed = 0.0;
    $again = static function (array $tests, float $slowdown) use (&$left, &$slowed, $directory): WatchedStream {
        $left = $tests;
        $slowed = $slowdown;

        return new WatchedStream(watchedProcess(''), sprintf('%s/results-1-2.jsonl', $directory), [], static fn(): NotGiven => NotGiven::value());
    };
    $started = microtime(as_float: true);

    $wrote = new StreamWatch($directory, new StreamSlowdown(), new LiveProcesses())->ended([new WatchedStream($stuck, $results, ['a', 'stuck', 'b'], $again)]);

    expect([$wrote, $left, $slowed, $stuck->isRunning()])->toBe([[$results, sprintf('%s/results-1-2.jsonl', $directory)], ['b'], 3.5, false])
        ->and(microtime(as_float: true) - $started)->toBeLessThan(30.0)
        ->and(glob(sprintf('%s/live-*', $directory)))->toBe([])
        ->and(ServedProjects::until(static fn(): bool => shell_exec(sprintf('pgrep -f %s', escapeshellarg('pcntl_fork(); sleep(60);'))) === null))->toBeTrue();
});

it('starts one in a stopped stream\'s place again of each test it ended while a child it forked there had not written how it came out, past a line cut short', function (): void {
    $results = sprintf('%s/results-1-0.jsonl', Scratch::directory());
    file_put_contents($results, implode('', [
        StreamLine::child('m2', 'b', failed: false, seconds: 0.1),
        StreamLine::forked('m1', 'a'),
        "{\"k\":\"par\n",
        StreamLine::forked('m2', 'b'),
        StreamLine::forked('m3', 'c'),
        StreamLine::parent('a', passed: true, seconds: 0.1),
        StreamLine::parent('b', passed: true, seconds: 0.1),
        StreamLine::parent('c', passed: true, seconds: 0.1),
        StreamLine::timedOut('m3', 'c'),
    ]));
    $left = [];
    $again = static function (array $tests) use (&$left): NotGiven {
        $left = $tests;

        return NotGiven::value();
    };

    new WatchedStream(watchedProcess(''), $results, ['a', 'b', 'c', 'stuck', 'd'], $again)->againWithout('stuck', 2.0);

    expect($left)->toBe(['a', 'd']);
});

it('waits for a stream within its deadline, takes away the mark one leaves, and starts none in the place of one that ran whole files or ended every test', function (): void {
    $directory = Scratch::directory();
    $started = [];
    $never = static function (array $tests) use (&$started): NotGiven {
        $started[] = $tests;

        return NotGiven::value();
    };
    $running = new WatchedStream(watchedProcess('usleep(1000000);'), 'running', ['slow'], $never);
    file_put_contents(sprintf('%s/live-%d', $directory, (int) $running->pid), sprintf('{"t": "slow", "d": %F}', microtime(as_float: true) + 60.0));
    $whole = new WatchedStream(watchedProcess('pcntl_fork(); sleep(60);'), 'whole', [], $never);
    file_put_contents(sprintf('%s/live-%d', $directory, (int) $whole->pid), '{"t": "stuck", "d": 0}');
    $ended = sprintf('%s/results-1-2.jsonl', $directory);
    file_put_contents($ended, StreamLine::parent('a', passed: true, seconds: 0.1));
    $done = new WatchedStream(watchedProcess('pcntl_fork(); sleep(60);'), $ended, ['a'], $never);
    file_put_contents(sprintf('%s/live-%d', $directory, (int) $done->pid), '{"t": "a", "d": 0}');

    $wrote = new StreamWatch($directory, new StreamSlowdown(), new LiveProcesses())->ended([$running, $whole, $done]);

    expect($wrote)->toEqualCanonicalizing(['running', 'whole', $ended])
        ->and($started)->toBe([])
        ->and($running->process->getExitCode())->toBe(0)
        ->and(glob(sprintf('%s/live-*', $directory)))->toBe([]);
});

it('starts a stream in a place one round of streams on, so its files are its own, at the slowdown it is given', function (): void {
    $next = new StreamStart(2, 1, 4, [], ['t' => 1.0], 8, ['--x'], keepsPcov: true)->next(2.0);

    expect([$next->pass, $next->at, $next->round, $next->times, $next->cores, $next->selecting, $next->keepsPcov, $next->slowdown])
        ->toBe([2, 5, 4, ['t' => 1.0], 8, ['--x'], true, 2.0])
        ->and($next->next(4.0)->at)->toBe(9);
});

it('starts a stream in a stopped one\'s place at the backoff times the slowdown that one reached, never under as fast as the map', function (): void {
    expect([
        new StreamPace(on: true)->after(1.0),
        new StreamPace(on: true)->after(3.0),
        new StreamPace(on: true, backoff: 1.0)->after(3.0),
        new StreamPace(on: true, backoff: 3.0)->after(0.5),
        new StreamPace(on: true, backoff: 0.5)->after(2.0),
    ])->toBe([2.0, 6.0, 3.0, 3.0, 2.0]);
});

it('runs no more queued streams at once than it is given, starting the next, in the queue\'s order, as one ends', function (): void {
    $directory = Scratch::directory();
    $never = static fn(): NotGiven => NotGiven::value();
    $started = [];
    $most = 0;
    $live = [];
    $queued = [];

    foreach (['first', 'second', 'third'] as $name) {
        $queued[] = static function () use ($name, $never, &$started, &$most, &$live): WatchedStream {
            $live = array_values(array_filter($live, static fn(Process $process): bool => $process->isRunning()));
            $before = $live === [] ? '' : sprintf('while (posix_kill(%d, 0)) { usleep(1000); } ', (int) $live[count($live) - 1]->getPid());
            $process = watchedProcess(sprintf('%susleep(200000);', $before));
            $live[] = $process;
            $started[] = $name;
            $most = max($most, count($live));

            return new WatchedStream($process, $name, [], $never);
        };
    }

    $wrote = new StreamWatch($directory, new StreamSlowdown(), new LiveProcesses())->ended($queued, 2);

    expect([$wrote, $started, $most])->toBe([['first', 'second', 'third'], ['first', 'second', 'third'], 2]);
});
