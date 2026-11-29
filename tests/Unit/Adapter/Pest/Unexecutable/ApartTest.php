<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\Command;
use NightWorksIO\MutationGate\Adapter\Pest\Project;
use NightWorksIO\MutationGate\Adapter\Pest\Unexecutable\Apart;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Runner\Ran;
use NightWorksIO\MutationGate\Core\Runner\WorkerSlots;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Time\Unlimited;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\ShellFake;

afterEach(function (): void {
    Scratch::sweep();
});

/** A project in a scratch directory, with a log at each of these names an earlier run left. */
function apartProject(string ...$logs): Project
{
    $root = (string) realpath(Scratch::directory());

    foreach ($logs as $log) {
        Scratch::write($root, $log, 'an earlier run');
    }

    return Project::at($root, Paths::none(), Path::of('.mutation-gate'), Path::of('vendor'));
}

/** A shell that ends each command as its name says the first time it runs, and passing every time after. */
function apartShell(): ShellFake
{
    $ran = [];

    return new ShellFake(static function (Command $command) use (&$ran): Ran {
        $name = $command->arguments()[0];
        $again = array_key_exists($name, $ran);
        $ran[$name] = true;

        return match (true) {
            $again, $name === 'passes' => Ran::finished(succeeded: true, output: $name),
            $name === 'stops' => Ran::stopped($name),
            default => Ran::finished(succeeded: false, output: $name),
        };
    });
}

it('runs a set that failed beside another again with none beside it, its log removed first, and leaves one that passed or stopped as it ended', function (): void {
    $at = apartProject('0.xml', '1.xml', '2.xml');
    $shell = apartShell();
    $logs = array_map(static fn(string $log): string => sprintf('%s/%s', $at->root(), $log), ['0.xml', '1.xml', '2.xml']);

    $ends = new Apart($at, $shell, WorkerSlots::alone(), static fn(): Unlimited => Unlimited::time())
        ->ends([Command::of('passes'), Command::of('fails'), Command::of('stops')], $logs);

    expect(array_map(static fn(Ran $ran): array => [$ran->succeeded(), $ran->wasStopped()], $ends))
        ->toBe([0 => [true, false], 2 => [false, true], 1 => [true, false]])
        ->and($shell->batches())->toBe([3, 1])
        ->and(array_map(is_file(...), $logs))->toBe([true, false, true]);
});

it('runs a set that failed with none beside it once', function (): void {
    $at = apartProject('0.xml');
    $shell = apartShell();

    $ends = new Apart($at, $shell, WorkerSlots::alone(), static fn(): Unlimited => Unlimited::time())
        ->ends([Command::of('fails')], [sprintf('%s/0.xml', $at->root())]);

    expect(array_map(static fn(Ran $ran): bool => $ran->succeeded(), $ends))->toBe([false])
        ->and($shell->batches())->toBe([1])
        ->and(is_file(sprintf('%s/0.xml', $at->root())))->toBeTrue();
});

it('gives a set no end where the time ran out before it could run again, and none of any where none could start', function (): void {
    $at = apartProject();
    $left = [Unlimited::time(), Seconds::none()];
    $shell = apartShell();
    $logs = [sprintf('%s/0.xml', $at->root()), sprintf('%s/1.xml', $at->root())];
    $leaving = static function () use (&$left): Seconds|Unlimited {
        return count($left) > 1 ? array_shift($left) : $left[0];
    };

    $ends = new Apart($at, $shell, WorkerSlots::alone(), $leaving)->ends([Command::of('passes'), Command::of('fails')], $logs);
    $none = new Apart($at, $shell, WorkerSlots::alone(), static fn(): Seconds => Seconds::none())->ends([Command::of('passes')], $logs);

    expect(array_keys($ends))->toBe([0])
        ->and($ends[0]->succeeded())->toBeTrue()
        ->and($none)->toBe([])
        ->and(new Apart($at, $shell, WorkerSlots::alone(), $leaving)->ends([], []))->toBe([]);
});
