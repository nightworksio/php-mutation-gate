<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\GitHub\ArtifactAccess;
use NightWorksIO\MutationGate\Adapter\GitHub\ProgressArtifacts;
use NightWorksIO\MutationGate\Adapter\GitHub\ProgressReport;
use NightWorksIO\MutationGate\Adapter\GitHub\ProgressReporter;
use NightWorksIO\MutationGate\Adapter\GitHub\RunArtifacts;
use NightWorksIO\MutationGate\Adapter\Pest\Split\OwnEnd;
use NightWorksIO\MutationGate\Adapter\Process\ErrorOutputLog;
use NightWorksIO\MutationGate\Adapter\Process\KeptLog;
use NightWorksIO\MutationGate\Adapter\Process\LiveProcesses;
use NightWorksIO\MutationGate\Adapter\Process\Running;
use NightWorksIO\MutationGate\Cli\SystemClock;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Ci\Variables;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\Http\Exchange;
use NightWorksIO\MutationGate\Core\Http\Reply;
use NightWorksIO\MutationGate\Core\Http\Request;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Plan\ShardId;
use NightWorksIO\MutationGate\Core\Proof\LedgerLimits;
use NightWorksIO\MutationGate\Core\Runner\Forking;
use NightWorksIO\MutationGate\Core\Runner\ProcessListing;
use NightWorksIO\MutationGate\Core\Runner\ProcessLog;
use NightWorksIO\MutationGate\Core\Runner\RunningProcesses;
use NightWorksIO\MutationGate\Core\Runner\Signal;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Written;
use NightWorksIO\MutationGate\Tests\Support\GaugeFake;
use NightWorksIO\MutationGate\Tests\Support\Listed;
use NightWorksIO\MutationGate\Tests\Support\RuntimeToken;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use Psr\Clock\ClockInterface;

afterEach(function (): void {
    putenv(ProcessLog::KEPT);
    Scratch::sweep();
});

/** An exchange that writes the method each request calls, or the blob it uploads, as a line of a file, and accepts it. */
function progressExchange(string $file): Exchange
{
    return new readonly class ($file) implements Exchange {
        public function __construct(private string $file)
        {
        }

        public function forked(): Exchange
        {
            return $this;
        }

        public function answer(Request $request): Reply
        {
            $method = basename($request->url());
            $said = $method === 'upload' ? sprintf('upload %s', $request->body()) : sprintf('%s %s', $method, $request->body());
            file_put_contents($this->file, sprintf("%s\n", str_replace("\n", '|', $said)), FILE_APPEND);

            return Reply::answered(200, '{"ok": true, "signed_upload_url": "https://blob.example/upload"}');
        }

        public function fetch(Request $request, LedgerLimits $limits, string $from): string
        {
            return '';
        }

        public function put(Request $request, LedgerLimits $limits, string $to): Written
        {
            return Written::to($to);
        }
    };
}

$listed = static fn(): Listed => new Listed(static fn(): ProcessListing => ProcessListing::printed("  1     0     1   100 00:01 init\n"));

$reporter = static fn(string $calls, Seconds $every, ArtifactAccess|CannotJudge|NotGiven|false $service = false, RunningProcesses|false $listing = false, Seconds|false $grace = false): ProgressReporter => ProgressReporter::startedWith(
    $every,
    $service === false ? ArtifactAccess::of(RuntimeToken::scoped('Actions.Results:run-1:job-7'), 'https://results.example/') : $service,
    Variables::of(['GITHUB_RUN_ATTEMPT' => '1']),
    Digest::of('abc'),
    ShardId::of(3),
    new SystemClock(),
    GaugeFake::silent(),
    progressExchange($calls),
    OwnEnd::by(...),
    $listing === false ? $listed() : $listing,
    $grace === false ? Seconds::of(10) : $grace,
);

/**
 * The reporter's loop run in this process, its clock telling these times one
 * after another and stopping it as it tells the last; a look past the last
 * fails the test.
 */
$looping = static function (string $file, Seconds $every, int $gate, float ...$times) use ($listed): void {
    $clock = new class (...$times) implements ClockInterface {
        private int $looks = 0;

        /** @var list<float> */
        private readonly array $times;

        public function __construct(float ...$times)
        {
            $this->times = array_values($times);
        }

        public function now(): DateTimeImmutable
        {
            $time = $this->times[$this->looks] ?? throw new LogicException('the loop looked at the clock after it was stopped');
            $this->looks++;

            if ($this->looks === count($this->times)) {
                new LiveProcesses()->signalledUnspared((int) getmypid(), Signal::Terminate);
            }

            return new DateTimeImmutable(sprintf('@%.2F', $time));
        }
    };
    $service = ArtifactAccess::of(RuntimeToken::scoped('Actions.Results:run-1:job-7'), 'https://results.example/');
    $reached = RunArtifacts::of($service, progressExchange($file));
    assert($reached instanceof RunArtifacts);
    $async = pcntl_async_signals(enable: false);

    try {
        ProgressReporter::report(
            $every,
            $reached,
            $clock,
            $gate,
            static fn(RunArtifacts $artifacts): ProgressArtifacts => ProgressArtifacts::of($artifacts, Digest::of('abc'), 1, ShardId::of(3)),
            ProgressReport::of(3, GaugeFake::silent(), sprintf('%s/said', Scratch::directory())),
            $listed(),
        );
    } finally {
        pcntl_signal(SIGTERM, SIG_DFL);
        pcntl_async_signals($async);
    }
};

$calls = static function (string $file, string $until): array {
    for ($look = 0; $look < 1200 && (!is_file($file) || !str_contains((string) file_get_contents($file), $until)); $look++) {
        Running::awaitAny(Seconds::of(0.025));
        clearstatcache();
    }

    return is_file($file) ? explode("\n", trim((string) file_get_contents($file))) : [];
};

it('leaves the shard\'s progress at once and then every so long, with the lines the gate said, and deletes the last once stopped', function () use ($reporter, $calls): void {
    $file = sprintf('%s/calls', Scratch::directory());
    $progress = $reporter($file, Seconds::of(0.3));
    KeptLog::over(ErrorOutputLog::to(sprintf('%s/log', Scratch::directory())))->say('judging src/A.php:3');
    $seen = $calls($file, 'progress-abc-1-3-2"');
    $kept = (string) getenv(ProcessLog::KEPT);
    $started = hrtime(as_number: true);
    $progress->stop();
    $stopped = (hrtime(as_number: true) - $started) / 1e9;
    $done = $calls($file, 'DeleteArtifact');
    Running::awaitAny(Seconds::of(0.3));
    $all = (string) file_get_contents($file);

    expect(array_values(array_filter($seen, static fn(string $call): bool => str_starts_with($call, 'CreateArtifact'))))->toContain(
        'CreateArtifact {"workflow_run_backend_id":"run-1","workflow_job_run_backend_id":"job-7","name":"mutation-gate-progress-abc-1-3-1","version":4}',
        'CreateArtifact {"workflow_run_backend_id":"run-1","workflow_job_run_backend_id":"job-7","name":"mutation-gate-progress-abc-1-3-2","version":4}',
    )->and(implode("\n", $seen))->toContain('judging src/A.php:3')
        ->and(implode("\n", $seen))->toContain('mutation-gate: shard 3, ')
        ->and(implode("\n", $seen))->toContain('0 MiB  00:01  pid 1 of 0  init')
        ->and(end($done))->toStartWith('DeleteArtifact')
        ->and(substr_count($all, 'DeleteArtifact'))->toBe(substr_count($all, 'CreateArtifact'))
        ->and($stopped)->toBeLessThan(5.0)
        ->and([$kept === '', is_file($kept)])->toBe([false, false])
        ->and(getenv(ProcessLog::KEPT))->toBeFalse();
})->skip(fn(): bool => ! Forking::isAvailable(), 'the reporter forks');

it('leaves its progress once until the next is due, and sleeps between its looks at the clock', function () use ($reporter, $calls): void {
    $file = sprintf('%s/calls', Scratch::directory());
    $spent = static function (): float {
        $usage = getrusage(mode: 1);
        $of = static fn(string $key): float => is_array($usage) && is_numeric($usage[$key] ?? null) ? (float) $usage[$key] : 0.0;

        return $of('ru_utime.tv_sec') + $of('ru_stime.tv_sec') + ($of('ru_utime.tv_usec') + $of('ru_stime.tv_usec')) / 1e6;
    };
    $before = $spent();
    $progress = $reporter($file, Seconds::of(30.0));
    $calls($file, 'FinalizeArtifact');
    Running::awaitAny(Seconds::of(3.0));
    $progress->stop();
    $all = implode("\n", $calls($file, 'DeleteArtifact'));

    expect(substr_count($all, 'CreateArtifact'))->toBe(1)
        ->and($spent() - $before)->toBeLessThan(1.0);
})->skip(fn(): bool => ! Forking::isAvailable(), 'the reporter forks');

it('reports in the process it is called in: at once, again once each next is due, napping between its looks, and deletes the last once stopped', function () use ($looping): void {
    $file = sprintf('%s/calls', Scratch::directory());
    $started = hrtime(as_number: true);
    $looping($file, Seconds::of(0.05), posix_getppid(), 100.0, 100.0, 100.01, 100.06, 100.07, 100.08);
    $napped = (hrtime(as_number: true) - $started) / 1e9;
    $all = (string) file_get_contents($file);

    expect(substr_count($all, 'CreateArtifact'))->toBe(2)
        ->and($all)->toContain('"name":"mutation-gate-progress-abc-1-3-1"', '"name":"mutation-gate-progress-abc-1-3-2"')
        ->and(substr_count($all, 'DeleteArtifact'))->toBe(2)
        ->and(substr(trim($all), (int) strrpos(trim($all), "\n") + 1))->toStartWith('DeleteArtifact')
        ->and($napped)->toBeGreaterThan(0.15);
})->skip(fn(): bool => ! Forking::isAvailable(), 'the reporter is signalled');

it('reports nothing in a process whose parent is not the gate', function () use ($looping): void {
    $file = sprintf('%s/calls', Scratch::directory());
    $looping($file, Seconds::of(0.05), 0, 100.0, 100.0);

    expect(is_file($file))->toBeFalse();
})->skip(fn(): bool => ! Forking::isAvailable(), 'the reporter is signalled');

it('leaves no progress without a service, with a progress of nothing, or where the token names no run', function (ArtifactAccess|CannotJudge|NotGiven $service, Seconds $every) use ($reporter): void {
    $file = sprintf('%s/calls', Scratch::directory());
    $progress = $reporter($file, $every, $service);
    Running::awaitAny(Seconds::of(0.1));
    $progress->stop();

    expect(is_file($file))->toBeFalse()
        ->and(getenv(ProcessLog::KEPT))->toBeFalse();
})->with([
    'no service' => [fn(): NotGiven => NotGiven::value(), fn(): Seconds => Seconds::of(0.1)],
    'a handoff that failed' => [fn(): CannotJudge => CannotJudge::because('unread'), fn(): Seconds => Seconds::of(0.1)],
    'no progress' => [fn(): ArtifactAccess => ArtifactAccess::of(RuntimeToken::scoped('Actions.Results:run-1:job-7'), 'https://results.example/'), fn(): Seconds => Seconds::of(0)],
    'no run in the token' => [fn(): ArtifactAccess => ArtifactAccess::of('a.e30.b', 'https://results.example/'), fn(): Seconds => Seconds::of(0.1)],
])->skip(fn(): bool => ! Forking::isAvailable(), 'the reporter forks');

it('lists the processes the shard runs through the system\'s own listing', function () use ($calls): void {
    $file = sprintf('%s/calls', Scratch::directory());
    $progress = ProgressReporter::started(
        Seconds::of(0.3),
        ArtifactAccess::of(RuntimeToken::scoped('Actions.Results:run-1:job-7'), 'https://results.example/'),
        Variables::of(['GITHUB_RUN_ATTEMPT' => '1']),
        Digest::of('abc'),
        ShardId::of(3),
        new SystemClock(),
        GaugeFake::silent(),
        progressExchange($file),
        OwnEnd::by(...),
        new LiveProcesses(),
    );
    $seen = $calls($file, 'upload ');
    $progress->stop();

    expect(implode("\n", $seen))->toContain('mutation-gate: shard 3, ')
        ->and(implode("\n", $seen))->toMatch('/processes: [1-9]\d*, the largest:\|\s+\d+ MiB\s+\S+\s+pid \d+ of \d+/');
})->skip(fn(): bool => ! Forking::isAvailable(), 'the reporter forks');

it('kills a reporter that outlives its grace, which leaves its artifact where it was', function () use ($reporter, $calls, $listed): void {
    $file = sprintf('%s/calls', Scratch::directory());
    $gate = posix_getpid();
    $deaf = new Listed(static function () use ($listed, $gate): ProcessListing {
        if (posix_getpid() !== $gate) {
            pcntl_signal(SIGTERM, SIG_IGN);
        }

        return $listed()->listed();
    });
    $progress = $reporter($file, Seconds::of(60.0), listing: $deaf, grace: Seconds::of(0.2));
    $calls($file, 'upload ');
    $started = hrtime(as_number: true);
    $progress->stop();
    $stopped = (hrtime(as_number: true) - $started) / 1e9;
    $left = (string) file_get_contents($file);
    Running::awaitAny(Seconds::of(0.7));

    expect($stopped)->toBeLessThan(5.0)
        ->and($stopped)->toBeGreaterThan(0.15)
        ->and(pcntl_wait($status, WNOHANG))->toBe(-1)
        ->and((string) file_get_contents($file))->toBe($left)
        ->and($left)->not->toContain('DeleteArtifact')
        ->and(getenv(ProcessLog::KEPT))->toBeFalse()
        ->and(pcntl_signal_get_handler(SIGTERM))->toBe(SIG_DFL);
})->skip(fn(): bool => ! Forking::isAvailable(), 'the reporter forks');
