<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Cost\Shares;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Mutant\Location;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\Mutation;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\OutOfTime;
use NightWorksIO\MutationGate\Core\Mutant\Reason;
use NightWorksIO\MutationGate\Core\Proof\GateRelease;
use NightWorksIO\MutationGate\Core\Proof\Measurement;
use NightWorksIO\MutationGate\Core\Proof\Timing;
use NightWorksIO\MutationGate\Core\Proof\Timings;
use NightWorksIO\MutationGate\Core\Test\Group;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Time\Instant;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Time\Unmeasured;
use NightWorksIO\MutationGate\Core\Unit\Unit;
use NightWorksIO\MutationGate\Core\Unit\Units;

$makeAt = static fn(): Instant => Instant::at(new DateTimeImmutable('2026-09-29T20:48:17Z'));

$makeMeasured = static fn(): Measurement => Measurement::of(Seconds::of(60.0), 'pest', $makeAt());

$mutant = static fn(string $file, int $line, Seconds|Unmeasured $duration): Mutant => Mutant::of(
    MutantId::hash(Path::of($file), 'Plus', sprintf('-%d', $line), 0),
    sprintf('%d', $line),
    Location::of(Path::of($file), Line::of($line), Line::of($line)),
    Mutation::of('Plus', MutatorFamily::Arithmetic, sprintf('-%d', $line)),
    MutantStatus::Killed,
    $duration,
);

$timing = static fn(string $unit, float $seconds): Timing => Timing::of(
    Path::of($unit),
    Seconds::of($seconds),
    'pest',
    $makeAt(),
);

it('shares the time a shard spent among its units by their mutants\' durations', function () use (
    $makeMeasured,
    $mutant,
    $timing,
): void {
    $measured = $makeMeasured();

    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $mutants = Mutants::of(
        $mutant('src/A.php', 1, Seconds::of(1.0)),
        $mutant('src/B.php', 1, Seconds::of(1.0)),
        $mutant('src/A.php', 2, Seconds::of(2.0)),
    );

    expect(Shares::of($units, $mutants, CoverageMap::of(), $measured))
        ->toEqual(Timings::of($timing('src/A.php', 45.0), $timing('src/B.php', 15.0)));
});

it('learns a unit the budget left mutants of as the whole unit would have taken, and one it left none of as it ran', function () use (
    $makeMeasured,
    $mutant,
    $timing,
): void {
    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $mutants = Mutants::of(
        $mutant('src/A.php', 1, Seconds::of(1.0)),
        $mutant('src/A.php', 2, Seconds::of(1.0))->unjudged(OutOfTime::BeforeRunning),
        $mutant('src/A.php', 3, Seconds::of(1.0))->unjudged(OutOfTime::BeforeControlling),
        $mutant('src/B.php', 1, Seconds::of(1.0)),
        $mutant('src/B.php', 2, Seconds::of(1.0))->unjudged(Reason::that('not the budget')),
    );

    expect(Shares::of($units, $mutants, CoverageMap::of(), $makeMeasured()))
        ->toEqual(Timings::of($timing('src/A.php', 90.0), $timing('src/B.php', 30.0)));
});

it('shares by proportion however short the durations', function () use ($makeMeasured, $mutant, $timing): void {
    $measured = $makeMeasured();

    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $mutants = Mutants::of($mutant('src/A.php', 1, Seconds::of(0.25)), $mutant('src/B.php', 1, Seconds::of(0.75)));

    expect(Shares::of($units, $mutants, CoverageMap::of(), $measured))
        ->toEqual(Timings::of($timing('src/A.php', 15.0), $timing('src/B.php', 45.0)));
});

it('stands in for a mutant with no duration with the time the tests covering its line took', function () use (
    $makeMeasured,
    $mutant,
    $timing,
): void {
    $measured = $makeMeasured();

    $coverage = CoverageMap::of()
        ->covered(Path::of('src/A.php'), Line::of(3), TestId::of('ATest::first'))
        ->covered(Path::of('src/A.php'), Line::of(3), TestId::of('ATest::second'))
        ->covered(Path::of('src/B.php'), Line::of(5), TestId::of('BTest::timed'))
        ->covered(Path::of('src/B.php'), Line::of(5), TestId::of('BTest::untimed'))
        ->covered(Path::of('src/B.php'), Line::of(9), TestId::of('BTest::elsewhere'))
        ->timed(TestId::of('ATest::first'), Seconds::of(2.0))
        ->timed(TestId::of('ATest::second'), Seconds::of(1.0))
        ->timed(TestId::of('BTest::timed'), Seconds::of(1.0))
        ->timed(TestId::of('BTest::elsewhere'), Seconds::of(7.0));
    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $mutants = Mutants::of(
        $mutant('src/A.php', 3, Unmeasured::duration()),
        $mutant('src/B.php', 5, Unmeasured::duration()),
    );

    expect(Shares::of($units, $mutants, $coverage, $measured))
        ->toEqual(Timings::of($timing('src/A.php', 45.0), $timing('src/B.php', 15.0)));
});

it('stands in for a mutant that spans lines with the time of the tests of every line it spans, each once', function () use (
    $makeMeasured,
    $timing,
): void {
    $measured = $makeMeasured();

    $coverage = CoverageMap::of()
        ->covered(Path::of('src/A.php'), Line::of(3), TestId::of('ATest::first'))
        ->covered(Path::of('src/A.php'), Line::of(4), TestId::of('ATest::first'))
        ->covered(Path::of('src/A.php'), Line::of(4), TestId::of('ATest::second'))
        ->covered(Path::of('src/B.php'), Line::of(5), TestId::of('BTest::timed'))
        ->timed(TestId::of('ATest::first'), Seconds::of(2.0))
        ->timed(TestId::of('ATest::second'), Seconds::of(1.0))
        ->timed(TestId::of('BTest::timed'), Seconds::of(1.0));
    $spanning = Mutant::of(
        MutantId::hash(Path::of('src/A.php'), 'Plus', '-3', 0),
        '3',
        Location::of(Path::of('src/A.php'), Line::of(3), Line::of(4)),
        Mutation::of('Plus', MutatorFamily::Arithmetic, '-3'),
        MutantStatus::Killed,
        Unmeasured::duration(),
    );
    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $single = Mutant::of(
        MutantId::hash(Path::of('src/B.php'), 'Plus', '-5', 0),
        '5',
        Location::of(Path::of('src/B.php'), Line::of(5), Line::of(5)),
        Mutation::of('Plus', MutatorFamily::Arithmetic, '-5'),
        MutantStatus::Killed,
        Unmeasured::duration(),
    );

    expect(Shares::of($units, Mutants::of($spanning, $single), $coverage, $measured))
        ->toEqual(Timings::of($timing('src/A.php', 45.0), $timing('src/B.php', 15.0)));
});

it('shares the time equally among the units that ran where nothing was timed', function () use (
    $makeMeasured,
    $mutant,
    $timing,
): void {
    $measured = $makeMeasured();

    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $mutants = Mutants::of(
        $mutant('src/A.php', 1, Unmeasured::duration()),
        $mutant('src/B.php', 1, Unmeasured::duration()),
    );

    expect(Shares::of($units, $mutants, CoverageMap::of(), $measured))
        ->toEqual(Timings::of($timing('src/A.php', 30.0), $timing('src/B.php', 30.0)));
});

it('teaches nothing to a unit none of whose mutants ran', function (MutantStatus $never) use (
    $makeMeasured,
    $mutant,
    $timing,
): void {
    $measured = $makeMeasured();
    $unran = Mutant::of(
        MutantId::hash(Path::of('src/B.php'), 'Plus', '-1', 0),
        '1',
        Location::of(Path::of('src/B.php'), Line::of(1), Line::of(1)),
        Mutation::of('Plus', MutatorFamily::Arithmetic, '-1'),
        $never,
        Seconds::of(40.0),
    );

    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $mutants = Mutants::of($mutant('src/A.php', 1, Seconds::of(2.0)), $unran);

    expect(Shares::of($units, $mutants, CoverageMap::of(), $measured))
        ->toEqual(Timings::of($timing('src/A.php', 60.0)));
})->with([
    'unjudged' => MutantStatus::Unjudged,
    'not reached' => MutantStatus::NotReached,
    'skipped' => MutantStatus::Skipped,
    'ignored by a marker' => MutantStatus::IgnoredByMarker,
    'equivalent' => MutantStatus::Equivalent,
]);

it('gives a unit with a mutant that ran no share for its mutants that did not', function () use (
    $makeMeasured,
    $mutant,
    $timing,
): void {
    $measured = $makeMeasured();
    $unjudged = Mutant::of(
        MutantId::hash(Path::of('src/A.php'), 'Plus', '-2', 0),
        '2',
        Location::of(Path::of('src/A.php'), Line::of(2), Line::of(2)),
        Mutation::of('Plus', MutatorFamily::Arithmetic, '-2'),
        MutantStatus::Unjudged,
        Seconds::of(90.0),
    );

    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $mutants = Mutants::of(
        $mutant('src/A.php', 1, Seconds::of(1.0)),
        $unjudged,
        $mutant('src/B.php', 1, Seconds::of(3.0)),
    );

    expect(Shares::of($units, $mutants, CoverageMap::of(), $measured))
        ->toEqual(Timings::of($timing('src/A.php', 15.0), $timing('src/B.php', 45.0)));
});

it('counts a mutant in a file under a held path for that path, and no file that only starts like it', function () use (
    $makeMeasured,
    $mutant,
    $timing,
): void {
    $measured = $makeMeasured();

    $units = Units::of(
        Unit::held(Path::of('src/Domain'), Group::named('holds:domain')),
        Unit::file(Path::of('src/DomainX.php')),
    );
    $mutants = Mutants::of(
        $mutant('src/Domain/Money.php', 1, Seconds::of(1.0)),
        $mutant('src/DomainX.php', 1, Seconds::of(3.0)),
    );

    expect(Shares::of($units, $mutants, CoverageMap::of(), $measured))
        ->toEqual(Timings::of($timing('src/Domain', 15.0), $timing('src/DomainX.php', 45.0)));
});

it('learns nothing from a shard with no units', function () use ($makeMeasured): void {
    $measured = $makeMeasured();

    expect(Shares::of(Units::none(), Mutants::none(), CoverageMap::of(), $measured))->toEqual(Timings::none());
});

it('records the gate that measured the shard on each timing it shares out', function () use ($makeAt, $mutant): void {
    $at = $makeAt();

    $units = Units::of(Unit::file(Path::of('src/Money.php')));
    $mutants = Mutants::of($mutant('src/Money.php', 3, Seconds::of(1.0)));
    $measured = Measurement::of(Seconds::of(60.0), 'pest', $at)->measuredBy(GateRelease::spelt('nightworksio/mutation-gate 1.2.0'));

    expect(array_map(
        static fn(Timing $timing): string => $timing->gate()->value(),
        [...Shares::of($units, $mutants, CoverageMap::of(), $measured)],
    ))->toBe(['nightworksio/mutation-gate 1.2.0']);
});
