<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Cli\Flow\Controlled;
use NightWorksIO\MutationGate\Cli\Flow\Controlling;
use NightWorksIO\MutationGate\Cli\Flow\Invoked;
use NightWorksIO\MutationGate\Cli\Flow\Invoking;
use NightWorksIO\MutationGate\Cli\Flow\PartedRuns;
use NightWorksIO\MutationGate\Cli\Flow\StepsOverlap;
use NightWorksIO\MutationGate\Cli\Flow\Stopwatch;
use NightWorksIO\MutationGate\Cli\Flow\SurvivorChecking;
use NightWorksIO\MutationGate\Cli\Flow\TimeLeft;
use NightWorksIO\MutationGate\Config\HeavyMutants;
use NightWorksIO\MutationGate\Config\Setting;
use NightWorksIO\MutationGate\Core\Control\ControlRun;
use NightWorksIO\MutationGate\Core\Control\ControlRuns;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Hold\HeldCovered;
use NightWorksIO\MutationGate\Core\Mutant\Evidence;
use NightWorksIO\MutationGate\Core\Mutant\Evidences;
use NightWorksIO\MutationGate\Core\Mutant\Location;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\Mutation;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\Reason;
use NightWorksIO\MutationGate\Core\Runner\Forking;
use NightWorksIO\MutationGate\Core\Runner\MutationRequest;
use NightWorksIO\MutationGate\Core\Runner\MutationResult;
use NightWorksIO\MutationGate\Core\Runner\PendingControls;
use NightWorksIO\MutationGate\Core\Runner\Pool;
use NightWorksIO\MutationGate\Core\Runner\ProcessCount;
use NightWorksIO\MutationGate\Core\Runner\Workers;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Test\WholeSuite;
use NightWorksIO\MutationGate\Core\Time\Deadline;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Time\Unlimited;
use NightWorksIO\MutationGate\Tests\Support\Configs;
use NightWorksIO\MutationGate\Tests\Support\Flows;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\ScriptedRunner;
use NightWorksIO\MutationGate\Tests\Support\StoppedClock;
use NightWorksIO\MutationGate\Tests\Support\TickingClock;

afterEach(function (): void {
    Scratch::sweep();
});

it('controls kills where controls.kills is on and no split stream judges the mutants', function (): void {
    $split = ['runner' => 'pest', 'pest' => ['patch' => true], 'splitStream' => ['enabled' => true]];

    expect(Controlling::controlsKills(Configs::settings(['runner' => 'phpunit'])))->toBeTrue()
        ->and(Controlling::controlsKills(Configs::settings(['runner' => 'phpunit', 'controls' => ['kills' => false]])))->toBeFalse()
        ->and(Controlling::controlsKills(Configs::settings(['runner' => 'pest', 'pest' => ['patch' => true]])))->toBeTrue()
        ->and(Controlling::controlsKills(Configs::settings($split)))->toBe(! Forking::isAvailable());
});

it('bounds a kill\'s control by timeouts.controlMost in place of timeouts.most', function (): void {
    $settings = Configs::settings(['runner' => 'phpunit', 'timeouts' => ['controlMost' => 777]]);

    expect(Controlling::killBounds($settings, Pool::single())->most()->seconds())->toBe(777.0);
});

it('stops the controls started beside the survivors where no mutant asks for one after all', function (): void {
    $project = Flows::project();
    $adapters = Flows::adapters($project);
    $settings = Flows::settings();
    $clock = new TickingClock('2026-09-30T12:00:00+00:00', 2);
    $stopwatch = new Stopwatch($clock, $clock->now());
    $request = MutationRequest::of(Paths::of(Path::of('src/Money.php')), WholeSuite::tests());
    $stopped = 0;
    $pending = PendingControls::taking(
        static fn(): ControlRuns => ControlRuns::none(),
        static function () use (&$stopped): void {
            $stopped++;
        },
    );
    $controlling = new Controlling(
        $adapters,
        $settings,
        new TimeLeft(Unlimited::time(), $clock),
        $stopwatch,
        Flows::map(),
        HeldCovered::none(),
        new PartedRuns($adapters, $settings, Flows::map(), HeldCovered::none()),
    );

    $controlled = $controlling->controlled(
        Mutants::none(),
        $request,
        Evidences::none(),
        StepsOverlap::started($pending, $stopwatch->now(), 1, $request),
    );

    expect($controlled)->toBeInstanceOf(Controlled::class)
        ->and($stopped)->toBe(1);
});

/** A mutant of line 3 of a file, timed out at this limit, by its native id. */
function besideControlsTimedOut(string $file, string $nativeId, float $limit): Mutant
{
    return Mutant::of(
        MutantId::hash(Path::of($file), 'LessThan', sprintf("-<\n+%s", $nativeId), 0),
        $nativeId,
        Location::of(Path::of($file), Line::of(3), Line::of(3)),
        Mutation::of('LessThan', MutatorFamily::Boundary, sprintf("@@ @@\n-<\n+%s", $nativeId)),
        MutantStatus::TimedOut,
        Seconds::of($limit),
    )->withLimit(Seconds::of($limit));
}

/** The heavy mutant: four tests of 90 seconds each cover it, more than one run may take, so it is judged in parts. */
function besideControlsHeavy(): Mutant
{
    return besideControlsTimedOut('src/Money.php', 'heavy', 300.0);
}

/** A mutant timed out at six seconds whose one test of a second its control runs. */
function besideControlsLight(): Mutant
{
    return besideControlsTimedOut('src/Held.php', 'light', 6.0);
}

/** The map of both: four tests of 90 seconds each cover the heavy mutant's line, and one of a second the light's. */
function besideControlsMap(): CoverageMap
{
    $map = CoverageMap::of()
        ->covered(Path::of('src/Held.php'), Line::of(3), TestId::of('light'))
        ->timed(TestId::of('light'), Seconds::of(1.0));

    foreach (['a', 'b', 'c', 'd'] as $test) {
        $map = $map->covered(Path::of('src/Money.php'), Line::of(3), TestId::of($test))->timed(TestId::of($test), Seconds::of(90.0));
    }

    return $map;
}

/**
 * These mutants, invoked in a pool of three places with an hour left under this `timeouts.heavyBeside`, every
 * control and part ending so, with the size of each set of controls the runner was asked for, and how each mutant
 * came out, by its native id.
 *
 * @return array{list<int>, array<string, MutantStatus>}
 */
function besideControlsInvoked(ControlRun $ending, Setting $beside, Mutant ...$mutants): array
{
    return besideControlsRan(ScriptedRunner::fixture()->answering(Mutants::of(...$mutants), 0)->controlling($ending), $beside);
}

/**
 * What this runner was asked to control and how each of its mutants came out, invoked as besideControlsInvoked() does.
 *
 * @return array{list<int>, array<string, MutantStatus>}
 */
function besideControlsRan(ScriptedRunner $runner, Setting $beside): array
{
    $settings = Flows::settings($beside);
    $clock = new StoppedClock('2026-11-19T12:00:00+00:00');
    $adapters = Flows::adapters(Flows::project(), [], $runner);
    $deadline = Deadline::after($clock->now(), Seconds::of(3600.0));
    $stopwatch = new Stopwatch($clock, $clock->now());
    $map = besideControlsMap();
    $invoked = new Invoking(
        $adapters,
        $settings,
        $clock,
        $deadline,
        $stopwatch,
        $map,
        HeldCovered::none(),
        new SurvivorChecking($adapters, $clock, $deadline, Seconds::of(60.0), $stopwatch),
        new PartedRuns($adapters, $settings, $map, HeldCovered::none()),
    )->invoked(
        MutationRequest::of(Paths::of(Path::of('src/Money.php'), Path::of('src/Held.php')), WholeSuite::tests())
            ->across(Pool::of(ProcessCount::of(3), Workers::Fresh)),
    );
    $judged = [];

    foreach ($invoked instanceof Invoked ? $invoked->result->mutants() : throw new LogicException($invoked->why()) as $mutant) {
        $judged[$mutant->nativeId()] = $mutant->status();
    }

    return [array_map(static fn(array $asked): int => count($asked[0]), $runner->controlled()), $judged];
}

it('runs the first round of a heavy mutant\'s parts in the controls\' pool, behind the controls, and the next round after', function (): void {
    [$sets] = besideControlsInvoked(ControlRun::passed(Seconds::of(1.0)), HeavyMutants::firstRoundBesideControls(), besideControlsLight(), besideControlsHeavy());

    expect($sets)->toBe([4, 1]);
});

it('runs the first round after the controls under timeouts.heavyBeside off', function (): void {
    [$sets] = besideControlsInvoked(ControlRun::passed(Seconds::of(1.0)), HeavyMutants::firstRoundAfterControls(), besideControlsLight(), besideControlsHeavy());

    expect($sets)->toBe([1, 3, 1]);
});

it('controls a timeout a stream judged only where the stream names the test it stopped the child in', function (): void {
    $named = besideControlsLight()->because(Reason::overranStreamed(TestId::of('light')));
    $nameless = besideControlsLight();
    $streamed = static fn(Mutant $mutant): ScriptedRunner => ScriptedRunner::fixture()
        ->answeringInTurn(MutationResult::skippingNone(Mutants::of($mutant))
            ->withEvidence(Evidences::none()->with($mutant->id(), Evidence::none()->streamed())))
        ->controlling(ControlRun::passed(Seconds::of(1.0)));
    $beside = HeavyMutants::firstRoundBesideControls();

    expect(besideControlsRan($streamed($named), $beside))->toBe([[1], ['light' => MutantStatus::TimedOut]])
        ->and(besideControlsRan($streamed($nameless), $beside))->toBe([[], ['light' => MutantStatus::TimedOut]]);
});

it('judges every mutant as it judges each alone, and as it does with the first round after the controls', function (ControlRun $ending, array $judged): void {
    $beside = HeavyMutants::firstRoundBesideControls();
    [$lightAlone, $light] = besideControlsInvoked($ending, $beside, besideControlsLight());
    [, $heavy] = besideControlsInvoked($ending, $beside, besideControlsHeavy());
    [, $both] = besideControlsInvoked($ending, $beside, besideControlsLight(), besideControlsHeavy());
    [, $after] = besideControlsInvoked($ending, HeavyMutants::firstRoundAfterControls(), besideControlsLight(), besideControlsHeavy());

    expect($both)->toBe([...$light, ...$heavy])
        ->and($both)->toBe($judged)
        ->and($after)->toBe($judged)
        ->and($lightAlone)->toBe([1]);
})->with([
    'every run passes' => [
        fn(): ControlRun => ControlRun::passed(Seconds::of(1.0)),
        ['light' => MutantStatus::TimedOut, 'heavy' => MutantStatus::Survived],
    ],
    'every run fails' => [
        fn(): ControlRun => ControlRun::failed(TestIds::of(TestId::of('a'))),
        ['light' => MutantStatus::FailsUnmutated, 'heavy' => MutantStatus::Killed],
    ],
]);
