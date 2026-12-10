<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Runner\Ending;
use NightWorksIO\MutationGate\Core\Runner\Overrun;
use NightWorksIO\MutationGate\Core\Runner\Ran;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Time\Unmeasured;

it('is a program that finished, and whether it succeeded', function (): void {
    $passed = Ran::finished(succeeded: true, output: 'OK');
    $failed = Ran::finished(succeeded: false, output: 'FAILED');

    expect([$passed->succeeded(), $passed->wasStopped(), $passed->ending(), $passed->output()])
        ->toBe([true, false, Ending::Succeeded, 'OK'])
        ->and([$failed->succeeded(), $failed->wasStopped(), $failed->ending(), $failed->output()])
        ->toBe([false, false, Ending::Failed, 'FAILED']);
});

it('is a program that exited with a code, which succeeded where it is 0, and keeps the code', function (): void {
    $passed = Ran::exited(0, 'OK');
    $failed = Ran::exited(3, 'FAILED');

    expect([$passed->succeeded(), $passed->ending(), $passed->exitCode(), $passed->output()])
        ->toBe([true, Ending::Succeeded, 0, 'OK'])
        ->and([$failed->succeeded(), $failed->ending(), $failed->exitCode(), $failed->output()])
        ->toBe([false, Ending::Failed, 3, 'FAILED'])
        ->and($failed->took(Seconds::of(1.5))->exitCode())->toBe(3);
});

it('ended killed for memory where the system killed a process of it and it did not succeed, and succeeded where it exited 0', function (): void {
    expect([
        Ran::exited(3, 'x.', killedForMemory: true)->ending(),
        Ran::signalled(9, 'x.', killedForMemory: true)->ending(),
        Ran::exited(0, 'x.', killedForMemory: true)->ending(),
        Ran::signalled(9, 'x.', killedForMemory: true)->took(Seconds::of(1.0))->ending(),
    ])->toBe([Ending::KilledForMemory, Ending::KilledForMemory, Ending::Succeeded, Ending::KilledForMemory])
        ->and(Ran::signalled(9, 'x.', killedForMemory: true)->exitCode())->toBe(137);
});

it('has no exit code where it was stopped, or finished with none read, and did not succeed where none was read', function (): void {
    expect(Ran::stopped('half')->exitCode())->toEqual(NotGiven::value())
        ->and(Ran::finished(succeeded: false, output: '')->exitCode())->toEqual(NotGiven::value())
        ->and(Ran::exited(NotGiven::value(), 'out')->ending())->toBe(Ending::Failed)
        ->and(Ran::exited(NotGiven::value(), 'out')->exitCode())->toEqual(NotGiven::value());
});

it('is a program stopped at its deadline, which did not succeed', function (): void {
    $stopped = Ran::stopped('half');

    expect([$stopped->wasStopped(), $stopped->succeeded(), $stopped->ending(), $stopped->output()])
        ->toBe([true, false, Ending::Stopped, 'half']);
});

it('took no time it measured, until it is told how long it took', function (): void {
    $ran = Ran::stopped('half');

    expect($ran->duration())->toEqual(Unmeasured::duration())
        ->and($ran->took(Seconds::of(1.5))->duration())->toEqual(Seconds::of(1.5))
        ->and($ran->took(Seconds::of(1.5))->ending())->toBe(Ending::Stopped)
        ->and($ran->took(Seconds::of(1.5))->output())->toBe('half');
});

it('says how long a run took only where the shell measured it', function (): void {
    expect(Ran::finished(succeeded: true, output: '')->took(Seconds::of(1.5))->timed())->toEqual(Seconds::of(1.5))
        ->and(Ran::finished(succeeded: true, output: '')->timed())->toBeInstanceOf(CannotJudge::class)
        ->and(Ran::stopped('')->timed())->toBeInstanceOf(CannotJudge::class);
});

it('was ended by a signal where its exit code is 128 plus a signal\'s number, from 1 to 64', function (): void {
    expect(Ran::exited(129, '')->endedBySignal())->toBeTrue()
        ->and(Ran::exited(192, '')->endedBySignal())->toBeTrue()
        ->and(Ran::exited(128, '')->endedBySignal())->toBeFalse()
        ->and(Ran::exited(193, '')->endedBySignal())->toBeFalse()
        ->and(Ran::exited(NotGiven::value(), '')->endedBySignal())->toBeFalse()
        ->and(Ran::stopped('')->endedBySignal())->toBeFalse();
});

it('is a program a signal ended, as a shell reports it: 128 and the signal', function (): void {
    $killed = Ran::signalled(9, 'Killed');

    expect([$killed->exitCode(), $killed->endedBySignal(), $killed->output()])->toBe([137, true, 'Killed']);
});

it('is a program stopped at its silence limit, which was stopped, did not succeed and has no exit code', function (): void {
    $silenced = Ran::silenced('quiet');

    expect([$silenced->wasSilenced(), $silenced->wasStopped(), $silenced->succeeded(), $silenced->ending(), $silenced->output()])
        ->toBe([true, true, false, Ending::Silenced, 'quiet'])
        ->and($silenced->exitCode())->toEqual(NotGiven::value())
        ->and(Ran::stopped('late')->wasSilenced())->toBeFalse();
});

it('is a program stopped where a test ran past its own limit, which names the test, and keeps it once timed', function (): void {
    $overrun = Overrun::of(TestId::of('Money::adds'), Seconds::of(3.0));
    $overran = Ran::overran($overrun, 'both', 'out')->took(Seconds::of(3.2));

    expect([$overran->wasSilenced(), $overran->wasStopped(), $overran->succeeded(), $overran->ending(), $overran->output(), $overran->printed()])
        ->toBe([true, true, false, Ending::Silenced, 'both', 'out'])
        ->and($overran->overrun())->toEqual($overrun)
        ->and($overran->duration())->toEqual(Seconds::of(3.2))
        ->and($overran->exitCode())->toEqual(NotGiven::value())
        ->and(Ran::silenced('quiet')->overrun())->toEqual(NotGiven::value())
        ->and(Ran::overran($overrun, 'both')->printed())->toBe('both');
});

it('says nothing where it was halted with nothing to say', function (): void {
    expect(Ran::halted()->output())->toBe('')
        ->and(Ran::halted('late')->output())->toBe('late');
});
