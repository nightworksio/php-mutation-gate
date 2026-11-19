<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Outbreak\Outbreak;
use NightWorksIO\MutationGate\Cli\Flow\CoverageEntries;
use NightWorksIO\MutationGate\Cli\Flow\DecidingConfig;
use NightWorksIO\MutationGate\Cli\Flow\Handoff;
use NightWorksIO\MutationGate\Cli\Flow\Inventory;
use NightWorksIO\MutationGate\Cli\Flow\KeptCoverage;
use NightWorksIO\MutationGate\Cli\Flow\Mode;
use NightWorksIO\MutationGate\Cli\Flow\Planning;
use NightWorksIO\MutationGate\Cli\Flow\Setup;
use NightWorksIO\MutationGate\Cli\Flow\ShardDeadline;
use NightWorksIO\MutationGate\Cli\Flow\Workspace;
use NightWorksIO\MutationGate\Config\Ignores;
use NightWorksIO\MutationGate\Config\Outbreak as OutbreakSettings;
use NightWorksIO\MutationGate\Config\OutbreakCache;
use NightWorksIO\MutationGate\Config\Runner as ConfiguredRunner;
use NightWorksIO\MutationGate\Config\Shards as ConfiguredShards;
use NightWorksIO\MutationGate\Config\Timeouts;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Change\Change;
use NightWorksIO\MutationGate\Core\Change\Changes;
use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\Ci\RunOn;
use NightWorksIO\MutationGate\Core\Ci\Variables;
use NightWorksIO\MutationGate\Core\Cost\CostBasis;
use NightWorksIO\MutationGate\Core\Cost\StartUpSamples;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMapFile;
use NightWorksIO\MutationGate\Core\Coverage\CoveredLine;
use NightWorksIO\MutationGate\Core\Coverage\EntryKeys;
use NightWorksIO\MutationGate\Core\Coverage\KeptMap;
use NightWorksIO\MutationGate\Core\Coverage\MapLimits;
use NightWorksIO\MutationGate\Core\Coverage\MeasuredAt;
use NightWorksIO\MutationGate\Core\Coverage\Unplaced;
use NightWorksIO\MutationGate\Core\File\Contents;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Lines;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\GateCommand;
use NightWorksIO\MutationGate\Core\Hold\MeasuredHolds;
use NightWorksIO\MutationGate\Core\Matrix\MatrixKind;
use NightWorksIO\MutationGate\Core\Matrix\NotFull;
use NightWorksIO\MutationGate\Core\Mutant\Marker;
use NightWorksIO\MutationGate\Core\Mutant\Markers;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\Mutators;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Order\Enclosing;
use NightWorksIO\MutationGate\Core\Order\KillHistory;
use NightWorksIO\MutationGate\Core\Order\Kills;
use NightWorksIO\MutationGate\Core\Order\Ranking;
use NightWorksIO\MutationGate\Core\Php\Nameless;
use NightWorksIO\MutationGate\Core\Plan\Cut;
use NightWorksIO\MutationGate\Core\Plan\LeftForks;
use NightWorksIO\MutationGate\Core\Plan\LeftMutant;
use NightWorksIO\MutationGate\Core\Plan\LeftoverShare;
use NightWorksIO\MutationGate\Core\Plan\Plan;
use NightWorksIO\MutationGate\Core\Plan\PlanFile;
use NightWorksIO\MutationGate\Core\Plan\PlanLearned;
use NightWorksIO\MutationGate\Core\Plan\SecondWave;
use NightWorksIO\MutationGate\Core\Plan\Shard;
use NightWorksIO\MutationGate\Core\Plan\ShardId;
use NightWorksIO\MutationGate\Core\Plan\StreamWall;
use NightWorksIO\MutationGate\Core\Proof\Companion;
use NightWorksIO\MutationGate\Core\Proof\Digests;
use NightWorksIO\MutationGate\Core\Proof\GateRelease;
use NightWorksIO\MutationGate\Core\Proof\Inputs;
use NightWorksIO\MutationGate\Core\Proof\Keys;
use NightWorksIO\MutationGate\Core\Proof\Ledger;
use NightWorksIO\MutationGate\Core\Proof\LimitHistory;
use NightWorksIO\MutationGate\Core\Proof\Proof;
use NightWorksIO\MutationGate\Core\Proof\ProofEntry;
use NightWorksIO\MutationGate\Core\Proof\Run;
use NightWorksIO\MutationGate\Core\Proof\Scope;
use NightWorksIO\MutationGate\Core\Proof\Timing;
use NightWorksIO\MutationGate\Core\Proof\Timings;
use NightWorksIO\MutationGate\Core\Proof\Undigested;
use NightWorksIO\MutationGate\Core\Reach\Reason;
use NightWorksIO\MutationGate\Core\Reach\Reasons;
use NightWorksIO\MutationGate\Core\Runner\CoverageRead;
use NightWorksIO\MutationGate\Core\Runner\CoverageRun;
use NightWorksIO\MutationGate\Core\Runner\MemoryCap;
use NightWorksIO\MutationGate\Core\Runner\MemoryUnit;
use NightWorksIO\MutationGate\Core\Runner\Multiple;
use NightWorksIO\MutationGate\Core\Runner\Narrowing;
use NightWorksIO\MutationGate\Core\Runner\RunnerBehaviour;
use NightWorksIO\MutationGate\Core\Runner\Withheld;
use NightWorksIO\MutationGate\Core\Score\Floor;
use NightWorksIO\MutationGate\Core\Test\Group;
use NightWorksIO\MutationGate\Core\Test\Groups;
use NightWorksIO\MutationGate\Core\Test\SuiteName;
use NightWorksIO\MutationGate\Core\Test\Suites;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Test\TestNames;
use NightWorksIO\MutationGate\Core\Test\WholeSuite;
use NightWorksIO\MutationGate\Core\Time\Deadline;
use NightWorksIO\MutationGate\Core\Time\Instant;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Tree\Package;
use NightWorksIO\MutationGate\Core\Tree\Tree;
use NightWorksIO\MutationGate\Core\Tree\Trees;
use NightWorksIO\MutationGate\Core\Unit\Unit;
use NightWorksIO\MutationGate\Core\Unit\Units;
use NightWorksIO\MutationGate\Mutator\Engine\Engine;
use NightWorksIO\MutationGate\Tests\Fakes\ChangeSourceFake;
use NightWorksIO\MutationGate\Tests\Fakes\CiPlanFake;
use NightWorksIO\MutationGate\Tests\Fakes\CostModelFake;
use NightWorksIO\MutationGate\Tests\Fakes\KeepsProofsFake;
use NightWorksIO\MutationGate\Tests\Fakes\ProofStoreFake;
use NightWorksIO\MutationGate\Tests\Fakes\RepositoryFake;
use NightWorksIO\MutationGate\Tests\Fakes\RunnerFake;
use NightWorksIO\MutationGate\Tests\Fakes\ServedStateFake;
use NightWorksIO\MutationGate\Tests\Fakes\TreeSourceFake;
use NightWorksIO\MutationGate\Tests\Support\CachingEngine;
use NightWorksIO\MutationGate\Tests\Support\CoverageAsked;
use NightWorksIO\MutationGate\Tests\Support\Decoded;
use NightWorksIO\MutationGate\Tests\Support\Flows;
use NightWorksIO\MutationGate\Tests\Support\HandedMaps;
use NightWorksIO\MutationGate\Tests\Support\Moment;
use NightWorksIO\MutationGate\Tests\Support\Mutators\PlusToMinus;
use NightWorksIO\MutationGate\Tests\Support\NamesAsked;
use NightWorksIO\MutationGate\Tests\Support\OutbreakStandIn;
use NightWorksIO\MutationGate\Tests\Support\PeakMemoryFake;
use NightWorksIO\MutationGate\Tests\Support\Planned;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\ScriptedRunner;

afterEach(function (): void {
    Scratch::sweep();
});

$coverage = static fn(): CoverageRun => CoverageRun::of(WholeSuite::tests(), Workspace::coverage());

$makeMoney = static fn(): Unit => Unit::file(Path::of('src/Money.php'));
$makeHeld = static fn(): Unit => Unit::held(Path::of('src/Held.php'), Group::named('holds:src/Held.php'));

/** What a proof of the held unit records of its source as a plan found it. */
function heldAsNow(Plan|CannotJudge $plan): Inputs|Undigested
{
    $digests = $plan instanceof Plan ? $plan->digests() : Undigested::proof();

    return $digests instanceof Digests ? $digests->inputsOf(Path::of('src/Held.php'), Paths::none()) : $digests;
}

/** The units each shard of a plan runs, by the shard's number. */
$shards = static function (Plan|CannotJudge $plan): array {
    $units = [];

    foreach ($plan instanceof Plan ? $plan : [] as $shard) {
        $units[$shard->id()->number()] = [...$shard->units()];
    }

    return $plan instanceof Plan ? $units : [$plan->why()];
};

/** A plan over the project, with these ports in place of the fakes. */
$plan = (static fn(string $project, Mode $mode, Cut $cut, object ...$ports): Plan|CannotJudge => Planned::from(new Planning(
    Flows::adapters($project, [], ...$ports),
    Flows::settings(),
    Flows::setup(),
)->plan($mode, $coverage(), $cut, MatrixKind::FirstKiller)));

/** A plan over the project of a run that records this much of the kill matrix, with these ports in place of the fakes. */
$recordingPlan = (static fn(string $project, Mode $mode, MatrixKind $matrix, object ...$ports): Plan|CannotJudge => Planned::from(new Planning(
    Flows::adapters($project, [], ...$ports),
    Flows::settings(),
    Flows::setup(),
)->plan($mode, $coverage(), Cut::exactly(1), $matrix)));

it('plans every unit of a full run into shards, on the commit HEAD is at', function () use (
    $plan,
    $shards,
    $makeMoney,
    $makeHeld,
): void {
    $money = $makeMoney();
    $held = $makeHeld();

    $planned = $plan(Flows::project(), Mode::full(), Cut::exactly(2));

    expect($shards($planned))->toEqual([1 => [$held], 2 => [$money]])
        ->and($planned instanceof Plan ? $planned->commit() : $planned)->toEqual(Revision::ref(Flows::HEAD))
        ->and($planned instanceof Plan ? $planned->runOn() : $planned)
        ->toEqual(RunOn::at(Scope::branch('main'), Scope::branch('main')))
        ->and($planned instanceof Plan ? $planned->keys()->units() : $planned)
        ->toEqual(Paths::of(Path::of('src/Held.php'), Path::of('src/Money.php')))
        ->and($planned instanceof Plan ? $planned->keys()->keyOf(Path::of('src/Money.php')) : $planned)
        ->toBeInstanceOf(Digest::class)
        ->and($planned instanceof Plan ? $planned->considered()->changed() : $planned)->toEqual(Changes::none())
        ->and($planned instanceof Plan ? $planned->considered()->reach() : $planned)
        ->toEqual(Reasons::of(Reason::that('A full run considers every unit.')->widening()))
        ->and($planned instanceof Plan ? $planned->considered()->proved() : $planned)->toEqual(Units::none())
        ->and($planned instanceof Plan ? $planned->considered()->carried() : $planned)->toEqual(Units::none());
});

it('hands each shard which mutant subsumes which in its files where the run infers subsumed kills, and nothing in CI', function () use ($coverage): void {
    $planned = static function (bool $inCi) use ($coverage): bool {
        $project = Flows::project();
        new Planning(Flows::adapters($project, $inCi ? ['CI' => 'true'] : []), Flows::settings(), Flows::setup())
            ->plan(Mode::full(), $coverage(), Cut::exactly(1), MatrixKind::FirstKiller);

        return is_file(sprintf('%s/.mutation-gate/coverage/shard-1/subsumption.json', $project));
    };

    expect($planned(inCi: false))->toBeTrue()
        ->and($planned(inCi: true))->toBeFalse();
});

/** A plan under a 512M cap, where the suite's coverage run held this much and the runner reads this config. */
$cappedPlan = static function (
    MemoryCap|NotGiven $peak,
    string $phpUnit = '',
    bool $handedOver = false,
    string $config = 'phpunit.xml',
    string $reads = 'phpunit.xml',
) use ($coverage): Plan|CannotJudge {
    $setup = Flows::setup();
    $project = Flows::project();

    if ($phpUnit !== '') {
        Scratch::write($project, $config, $phpUnit);
    }

    return Planned::from(new Planning(
        Flows::adapters($project, [], RunnerFake::ofTheFixture()->definedBy(Paths::of(Path::of($reads)))),
        Flows::settings(ConfiguredRunner::uses('fake')->cappedAt(MemoryCap::of(512, MemoryUnit::Megabytes))),
        new Setup($setup->configFile, $setup->gate, $setup->installed, $setup->clock, new PeakMemoryFake($peak), DecidingConfig::unread(), GateCommand::installed()),
    )->plan(
        Mode::full(),
        $handedOver ? CoverageRead::from(Path::of('.mutation-gate/planned')) : $coverage(),
        Cut::exactly(2),
        MatrixKind::FirstKiller,
    ));
};

it('refuses to plan where the suite held more memory in its coverage run than the cap', function () use (
    $cappedPlan,
): void {
    expect($cappedPlan(MemoryCap::of(600, MemoryUnit::Megabytes)))->toEqual(CannotJudge::because(implode("\n", [
        'The largest process of the suite\'s coverage run held 600M resident, more than the 512M each mutant\'s',
        'process may hold, so its mutants cannot be judged under that cap. Resident memory counts more than',
        'memory_limit does. Raise runner.memory; doctor --measure says what the suite needs.',
    ])));
});

it('plans where the suite held no more than the cap, or the system did not count it', function (
    MemoryCap|NotGiven $peak,
) use ($cappedPlan): void {
    expect($cappedPlan($peak))->toBeInstanceOf(Plan::class);
})->with([
    'at the cap' => [fn(): MemoryCap => MemoryCap::of(512, MemoryUnit::Megabytes)],
    'not counted' => [fn(): NotGiven => NotGiven::value()],
]);

it('plans where the project\'s own memory_limit lifts the cap over the suite, or none binds it', function (
    string $limit,
) use ($cappedPlan): void {
    $phpUnit = sprintf('<phpunit><php><ini name="memory_limit" value="%s"/></php></phpunit>', $limit);

    expect($cappedPlan(MemoryCap::of(600, MemoryUnit::Megabytes), $phpUnit))->toBeInstanceOf(Plan::class);
})->with(['none' => ['-1'], 'higher' => ['1G']]);

it('refuses where the project\'s own memory_limit is lower than the suite, weighing it against the cap', function () use (
    $cappedPlan,
): void {
    $phpUnit = '<phpunit><php><ini name="memory_limit" value="256M"/></php></phpunit>';

    expect($cappedPlan(MemoryCap::of(600, MemoryUnit::Megabytes), $phpUnit))->toBeInstanceOf(CannotJudge::class);
});

it('weighs the memory_limit of the PHPUnit config the runner reads, not one it does not', function () use (
    $cappedPlan,
): void {
    $phpUnit = '<phpunit><php><ini name="memory_limit" value="1G"/></php></phpunit>';

    $peak = MemoryCap::of(600, MemoryUnit::Megabytes);

    expect($cappedPlan($peak, $phpUnit, config: 'config/phpunit.xml', reads: 'config/phpunit.xml'))
        ->toBeInstanceOf(Plan::class)
        ->and($cappedPlan($peak, $phpUnit, config: 'phpunit.xml', reads: 'config/phpunit.xml'))
        ->toBeInstanceOf(CannotJudge::class);
});

it('records in the plan the peak its coverage run measured, for every shard\'s memory triage', function () use (
    $cappedPlan,
): void {
    $measured = $cappedPlan(MemoryCap::of(200, MemoryUnit::Megabytes));
    $uncounted = $cappedPlan(NotGiven::value());
    $handed = $cappedPlan(MemoryCap::of(200, MemoryUnit::Megabytes), handedOver: true);

    expect($measured instanceof Plan ? $measured->briefing()->peak() : $measured)->toEqual(MemoryCap::of(200, MemoryUnit::Megabytes))
        ->and($uncounted instanceof Plan ? $uncounted->briefing()->peak() : $uncounted)->toEqual(NotGiven::value())
        ->and($handed instanceof Plan ? $handed->briefing()->peak() : $handed)->toEqual(NotGiven::value());
});

it('briefs every shard and the verdict that a run narrowed to the security mutators makes mutants with those alone', function () use (
    $plan,
): void {
    $secured = $plan(Flows::project(), Mode::full(), Cut::exactly(2), Narrowing::none()->toMutators(Mutators::named('security/HashEqualsToTrue')));
    $whole = $plan(Flows::project(), Mode::full(), Cut::exactly(2));

    expect($secured instanceof Plan ? $secured->briefing()->profile()->isSecurityOnly() : $secured)->toBeTrue()
        ->and($whole instanceof Plan ? $whole->briefing()->profile()->isSecurityOnly() : $whole)->toBeFalse()
        ->and($secured instanceof Plan && $whole instanceof Plan ? $secured->base() : $secured)
        ->not->toEqual($whole instanceof Plan ? $whole->base() : $whole);
});

it('briefs every shard and the verdict that a run narrowed to one suite runs its tests alone, and covers that suite alone', function () use (
    $plan,
): void {
    $runner = new CoverageAsked(RunnerFake::ofTheFixture(), CoverageMap::of());
    $suited = $plan(Flows::project(), Mode::full(), Cut::exactly(2), $runner, Narrowing::none()->toSuite(SuiteName::of('unit')));
    $whole = $plan(Flows::project(), Mode::full(), Cut::exactly(2));

    expect($suited instanceof Plan ? $suited->briefing()->profile()->suite() : $suited)->toEqual(SuiteName::of('unit'))
        ->and($runner->ran()[0]->suites())->toEqual(Suites::named(SuiteName::of('unit')))
        ->and($runner->ran()[0]->withheld())->toEqual(Withheld::standard()->and(Withheld::of('FAKE_CI_TOKEN')))
        ->and($suited instanceof Plan && $whole instanceof Plan ? $suited->base() : $suited)
        ->not->toEqual($whole instanceof Plan ? $whole->base() : $whole);
});

it('plans a map another job wrote, whatever this job\'s processes held', function () use ($cappedPlan): void {
    expect($cappedPlan(MemoryCap::of(600, MemoryUnit::Megabytes), handedOver: true))->toBeInstanceOf(Plan::class);
});

it('hands each shard the map of its own files', function () use ($plan): void {
    $project = Flows::project();
    $map = CoverageMap::of()
        ->covered(Path::of('src/Money.php'), Line::of(3), TestId::of('MoneyTest::adds'))
        ->covered(Path::of('src/Held.php'), Line::of(4), TestId::of('HeldTest::doubles'));
    $plan($project, Mode::full(), Cut::exactly(2), new CoverageAsked(RunnerFake::ofTheFixture(), $map));
    $handed = new Handoff(Flows::adapters($project)->project, HandedMaps::limits());

    expect($handed->read(ShardId::of(1)))
        ->toEqual(CoverageMapFile::decode(CoverageMapFile::encode($map->onlyFor(Paths::of(Path::of('src/Held.php'))), Unplaced::map()), HandedMaps::limits()))
        ->and($handed->read(ShardId::of(2)))
        ->toEqual(CoverageMapFile::decode(
            CoverageMapFile::encode($map->onlyFor(Paths::of(Path::of('src/Money.php'))), Unplaced::map()),
            HandedMaps::limits(),
        ));
});

it('hands each shard the kill history the ledgers learned, which enters no key and no plan digest', function () use (
    $plan,
): void {
    $ranked = Ranking::of(Kills::of(TestId::of('MoneyTest::adds'), 3));
    $history = KillHistory::none()
        ->withMutant(MutantId::hash(Path::of('src/Money.php'), 'Plus', '@@ @@', 0), $ranked)
        ->withFunction(Enclosing::named(Path::of('src/Money.php'), 'add'), $ranked)
        ->withFunction(Enclosing::named(Path::of('src/Held.php'), 'doubles'), $ranked);
    $store = new ProofStoreFake();
    $store->write(Scope::branch('main'), Ledger::empty()->withLearned($history));
    $project = Flows::project();
    $learned = $plan($project, Mode::full(), Cut::exactly(2), $store);
    $cold = $plan(Flows::project(), Mode::full(), Cut::exactly(2), new ProofStoreFake());
    $handed = new Handoff(Flows::adapters($project)->project, HandedMaps::limits());

    expect($handed->history(ShardId::of(2)))->toEqual($history->onlyIn(Paths::of(Path::of('src/Money.php'))))
        ->and($handed->history(ShardId::of(1)))->toEqual($history->onlyIn(Paths::of(Path::of('src/Held.php'))))
        ->and($learned instanceof Plan ? $learned->digest() : $learned)
        ->toEqual($cold instanceof Plan ? $cold->digest() : $cold)
        ->and($learned instanceof Plan ? $learned->keys() : $learned)
        ->toEqual($cold instanceof Plan ? $cold->keys() : $cold);
});

it('keys every unit by the whole timeouts.multiple it learned, where the config learns one', function () use ($coverage): void {
    $keys = static function (float $kill) use ($coverage): Keys|CannotJudge {
        $store = new ProofStoreFake();
        $store->write(Scope::branch('main'), Ledger::empty()->withLearned(
            LimitHistory::none()->afterKills(Multiple::of($kill)),
        ));
        $planned = Planned::from(new Planning(
            Flows::adapters(Flows::project(), [], $store),
            Flows::settings(Timeouts::learnedMultiple()),
            Flows::setup(),
        )->plan(Mode::full(), $coverage(), Cut::exactly(2), MatrixKind::FirstKiller));

        return $planned instanceof Plan ? $planned->keys() : $planned;
    };

    expect($keys(4.2))->toBeInstanceOf(Keys::class)
        ->and($keys(4.2))->toEqual($keys(4.9))
        ->and($keys(4.2))->not->toEqual($keys(5.1));
});

it('names the coverage map\'s tests once, withholding what every process withholds, outside keys and digest', function () use (
    $plan,
): void {
    $named = NamesAsked::of(RunnerFake::ofTheFixture());
    $unnamed = NamesAsked::refusing(RunnerFake::ofTheFixture(), 'Pest cannot list its tests.');
    $withNames = $plan(Flows::project(), Mode::full(), Cut::exactly(2), $named);
    $withoutNames = $plan(Flows::project(), Mode::full(), Cut::exactly(2), $unnamed);
    $tests = Flows::map()->tests();

    expect(array_slice($named->asked(), -1))->toEqual([[$tests, Withheld::standard()->and(Withheld::of('FAKE_CI_TOKEN'))]])
        ->and($withNames instanceof Plan ? $withNames->names() : $withNames)
        ->toEqual(RunnerFake::ofTheFixture()->names($tests, Withheld::nothing()))
        ->and($withoutNames instanceof Plan ? $withoutNames->names() : $withoutNames)
        ->toEqual(CannotJudge::because('Pest cannot list its tests.'))
        ->and($withNames instanceof Plan ? $withNames->digest() : $withNames)
        ->toEqual($withoutNames instanceof Plan ? $withoutNames->digest() : $withoutNames)
        ->and($withNames instanceof Plan ? $withNames->keys() : $withNames)
        ->toEqual($withoutNames instanceof Plan ? $withoutNames->keys() : $withoutNames);
});

it('says of each shard what its estimate rests on, and that a runner opening each shard opens on the coverage run\'s tests', function () use (
    $plan,
): void {
    $store = new ProofStoreFake();
    $store->write(
        Scope::branch('main'),
        Ledger::empty()->withTimings(Timings::of(
            Timing::of(Path::of('src/Held.php'), Seconds::of(50.0), 'fake', Moment::at('2026-09-30T10:00:00Z'))
                ->measuredBy(GateRelease::of(Flows::setup()->gate)),
        )),
    );
    $estimates = static function (RunnerFake $runner) use ($plan, $store): array {
        $planned = $plan(Flows::project(), Mode::full(), Cut::exactly(1), $store, new CostModelFake(Seconds::of(8.0)), $runner);

        return array_map(
            static fn(Shard $shard): array => [
                $shard->estimate()->part(CostBasis::Learned),
                $shard->estimate()->part(CostBasis::Guessed),
                $shard->estimate()->openingRun(),
            ],
            $planned instanceof Plan ? [...$planned] : [],
        );
    };

    expect($estimates(RunnerFake::ofTheFixture()->behaving(RunnerBehaviour::standard()->openingEachShard())))
        ->toEqual([[Seconds::of(50.0), Seconds::of(8.0), Seconds::of(0.2)]])
        ->and($estimates(RunnerFake::ofTheFixture()))->toEqual([[Seconds::of(50.0), Seconds::of(8.0), Seconds::none()]]);
});

it('estimates a unit no shard timed by what it measured of the first run, counting with the engine', function () use (
    $plan,
): void {
    $project = Flows::project();
    // Line 11, which MoneyTest::adds covers in 0.2 s, holds one addition.
    Scratch::write($project, 'src/Money.php', sprintf("<?php\n%sfunction add(\$a, \$b) { return \$a + \$b; }\n", str_repeat("\n", 9)));
    $planned = $plan($project, Mode::full(), Cut::exactly(1), new CostModelFake(Seconds::of(8.0)), Engine::with(new PlusToMinus()));
    $estimates = array_map(
        static fn(Shard $shard): array => [
            $shard->estimate()->part(CostBasis::Learned),
            $shard->estimate()->part(CostBasis::Measured),
            $shard->estimate()->part(CostBasis::Guessed),
        ],
        $planned instanceof Plan ? [...$planned] : [],
    );

    // The fake runner starts a run of no test in 1.5 s and runs one mutant at a time; a shard takes 2.5 times that.
    expect($estimates)->toEqual([[Seconds::of(0.0), Seconds::of(4.25), Seconds::of(0.0)]]);
});

it('counts nothing where every unit to run is timed, and starts only the runs of no test that measure the shards\' start-up', function () use ($plan): void {
    $store = new ProofStoreFake();
    $at = Moment::at('2026-09-30T10:00:00Z');
    $store->write(
        Scope::branch('main'),
        Ledger::empty()->withTimings(Timings::of(
            Timing::of(Path::of('src/Held.php'), Seconds::of(50.0), 'fake', $at)->measuredBy(GateRelease::of(Flows::setup()->gate)),
            Timing::of(Path::of('src/Money.php'), Seconds::of(30.0), 'fake', $at)->measuredBy(GateRelease::of(Flows::setup()->gate)),
        )),
    );
    $runner = ScriptedRunner::fixture();
    $planned = $plan(Flows::project(), Mode::full(), Cut::exactly(1), $runner, $store, Engine::with(new PlusToMinus()));

    expect($planned)->toBeInstanceOf(Plan::class)
        ->and($runner->startedUp())->toHaveCount(StartUpSamples::STANDARD)
        ->and($planned instanceof Plan ? [...$planned][0]->estimate()->part(CostBasis::Learned) : $planned)
        ->toEqual(Seconds::of(80.0));
});

it('learns nothing from a timing another release of the gate measured, or one no gate is recorded for, and measures that unit\'s first run', function () use ($plan): void {
    $project = Flows::project();
    Scratch::write($project, 'src/Money.php', sprintf("<?php\n%sfunction add(\$a, \$b) { return \$a + \$b; }\n", str_repeat("\n", 9)));
    $store = new ProofStoreFake();
    $at = Moment::at('2026-09-30T10:00:00Z');
    $store->write(
        Scope::branch('main'),
        Ledger::empty()->withTimings(Timings::of(
            Timing::of(Path::of('src/Money.php'), Seconds::of(30.0), 'fake', $at)->measuredBy(GateRelease::spelt('nightworksio/mutation-gate 0.9.0')),
            Timing::of(Path::of('src/Held.php'), Seconds::of(50.0), 'fake', $at),
        )),
    );
    $runner = ScriptedRunner::fixture();
    $planned = $plan($project, Mode::full(), Cut::exactly(1), $runner, $store, Engine::with(new PlusToMinus()));
    $estimate = $planned instanceof Plan ? [...$planned][0]->estimate() : null;

    expect($estimate?->part(CostBasis::Learned))->toEqual(Seconds::of(0.0))
        ->and($estimate?->part(CostBasis::Measured))->toEqual(Seconds::of(4.25))
        ->and($runner->startedUp())->not->toBe([]);
});

it('plans, guessing every unit, where its runs of no test cannot run', function () use ($plan): void {
    $project = Flows::project();
    Scratch::write($project, 'src/Money.php', sprintf("<?php\n%sfunction add(\$a, \$b) { return \$a + \$b; }\n", str_repeat("\n", 9)));
    $runner = ScriptedRunner::fixture()->startingUpIn(CannotJudge::because('Pest could not start'));
    $planned = $plan($project, Mode::full(), Cut::exactly(1), $runner, new CostModelFake(Seconds::of(8.0)), Engine::with(new PlusToMinus()));
    $estimates = array_map(
        static fn(Shard $shard): array => [
            $shard->estimate()->part(CostBasis::Measured),
            $shard->estimate()->part(CostBasis::Guessed),
        ],
        $planned instanceof Plan ? [...$planned] : [],
    );

    expect($planned)->toBeInstanceOf(Plan::class)
        ->and($estimates)->toEqual([[Seconds::of(0.0), Seconds::of(16.0)]]);
});

it('takes the packs the run reads from where an earlier job left them before it reads them, once', function () use ($coverage): void {
    $engine = new CachingEngine();

    new Planning(
        Flows::adapters(Flows::project(), [], $engine),
        Flows::settings(OutbreakSettings::on(), OutbreakCache::storedInActions()),
        Flows::setup(),
    )->plan(Mode::full(), $coverage(), Cut::exactly(1), MatrixKind::FirstKiller);

    expect($engine->pulls)->toHaveCount(1);
});

it('leaves the whole map, in CI and out, where every shard and a later local command read it', function () use (
    $plan,
): void {
    $local = Flows::project();
    $ci = Flows::project();
    $map = CoverageMap::of()->covered(Path::of('src/Money.php'), Line::of(3), TestId::of('MoneyTest::adds'));
    $plan($local, Mode::full(), Cut::exactly(1), new CoverageAsked(RunnerFake::ofTheFixture(), $map));
    new Planning(
        Flows::adapters($ci, ['CI' => 'true'], new CoverageAsked(RunnerFake::ofTheFixture(), $map)),
        Flows::settings(),
        Flows::setup(),
    )->plan(Mode::full(), CoverageRun::of(WholeSuite::tests(), Workspace::coverage()), Cut::exactly(1), MatrixKind::FirstKiller);

    $at = MeasuredAt::of(Revision::ref(Flows::HEAD), dirty: false);

    $left = static fn(string $project): KeptMap|CannotJudge => CoverageMapFile::kept(
        (string) file_get_contents(sprintf('%s/.mutation-gate/coverage/map.json.gz', $project)),
        MapLimits::standard(),
    );
    $locally = $left($local);

    expect($locally)->toEqual($left($ci))
        ->and($locally instanceof KeptMap ? [$locally->map(), $locally->measuredAt()] : $locally)->toEqual([$map, $at])
        ->and($locally instanceof KeptMap ? array_keys($locally->keys()->written()) : $locally)->toBe(['tests/MoneyTest.php']);
});

it('leaves the whole map saying where it was measured: where another job measured a map it read, and dirty where the tree is', function (): void {
    $read = Flows::project();
    $dirty = Flows::project();
    $elsewhere = MeasuredAt::of(Revision::ref('0123456789abcdef0123456789abcdef01234567'), dirty: false);
    $map = CoverageMap::of()->covered(Path::of('src/Money.php'), Line::of(3), TestId::of('MoneyTest::adds'));
    Scratch::write($read, 'handed/map.json.gz', CoverageMapFile::encode($map, $elsewhere));
    new Planning(Flows::adapters($read), Flows::settings(), Flows::setup())
        ->plan(Mode::full(), CoverageRead::from(Path::of('handed')), Cut::exactly(1), MatrixKind::FirstKiller);
    new Planning(
        Flows::adapters($dirty, [], RepositoryFake::onMain(Revision::ref(Flows::HEAD))->changed(), new CoverageAsked(RunnerFake::ofTheFixture(), $map)),
        Flows::settings(),
        Flows::setup(),
    )->plan(Mode::full(), CoverageRun::of(WholeSuite::tests(), Workspace::coverage()), Cut::exactly(1), MatrixKind::FirstKiller);

    expect(MeasuredAt::recordedIn((string) file_get_contents(sprintf('%s/.mutation-gate/coverage/map.json.gz', $read)), HandedMaps::limits()))
        ->toEqual($elsewhere)
        ->and(MeasuredAt::recordedIn((string) file_get_contents(sprintf('%s/.mutation-gate/coverage/map.json.gz', $dirty)), HandedMaps::limits()))
        ->toEqual(MeasuredAt::of(Revision::ref(Flows::HEAD), dirty: true));
});

it('cannot plan where it cannot leave the whole map', function () use ($plan): void {
    $project = Flows::project();
    Scratch::write($project, '.mutation-gate/coverage/map.json.gz/blocked', '');

    expect($plan($project, Mode::full(), Cut::exactly(1)))->toEqual(CannotJudge::because(
        sprintf('%s/.mutation-gate/coverage/map.json.gz could not be written.', $project),
    ));
});

it('measures the held units\' holding tests once, into the plan every shard reads', function () use ($plan): void {
    $planned = $plan(Flows::project(), Mode::full(), Cut::exactly(2));
    $held = $planned instanceof Plan ? $planned->briefing()->held() : $planned;

    expect($held instanceof MeasuredHolds ? iterator_to_array($held, preserve_keys: true) : $held)
        ->toEqual(['src/Held.php' => TestIds::of(TestId::of('HeldTest::doubles'))]);
});

it('asks for coverage withholding what every process that runs the project\'s code withholds', function () use (
    $plan,
): void {
    $runner = new CoverageAsked(RunnerFake::ofTheFixture(), CoverageMap::of());
    $plan(Flows::project(), Mode::full(), Cut::exactly(1), $runner);

    expect($runner->asked())->toHaveCount(2)
        ->and($runner->ran()[0]->withheld())->toEqual(Withheld::standard()->and(Withheld::of('FAKE_CI_TOKEN')))
        ->and($runner->ran()[0]->tests())->toEqual(WholeSuite::tests())
        ->and($runner->ran()[1]->withheld())->toEqual(Withheld::standard()->and(Withheld::of('FAKE_CI_TOKEN')))
        ->and($runner->ran()[1]->tests())->toEqual(Group::named('holds:src/Held.php'));
});

it('weighs each unit by what the cost model expects of it, with what the ledgers learned', function () use (
    $plan,
    $shards,
    $makeMoney,
    $makeHeld,
): void {
    $money = $makeMoney();
    $held = $makeHeld();

    $store = new ProofStoreFake();
    $store->write(
        Scope::branch('main'),
        Ledger::empty()->withTimings(Timings::of(
            Timing::of(Path::of('src/Held.php'), Seconds::of(50.0), 'fake', Moment::at('2026-09-30T10:00:00Z'))
                ->measuredBy(GateRelease::of(Flows::setup()->gate)),
        )),
    );

    expect($shards($plan(Flows::project(), Mode::full(), Cut::bySize(10, Seconds::of(0.0), 10), new CostModelFake(Seconds::of(1.0)))))
        ->toEqual([1 => [$held, $money]])
        ->and($shards($plan(Flows::project(), Mode::full(), Cut::bySize(10, Seconds::of(0.0), 10), new CostModelFake(Seconds::of(8.0)))))
        ->toHaveCount(2)
        ->and($shards($plan(Flows::project(), Mode::full(), Cut::bySize(10, Seconds::of(0.0), 10), $store)))
        ->toHaveCount(2);
});

it('drops every unit a proof with a matching key covers, and carries what the change does not reach', function () use (
    $plan,
    $shards,
    $makeMoney,
    $makeHeld,
): void {
    $money = $makeMoney();
    $held = $makeHeld();

    $project = Flows::project();
    $full = $plan($project, Mode::full(), Cut::exactly(1));
    $key = $full instanceof Plan ? $full->keys()->keyOf(Path::of('src/Money.php')) : $full;
    $base = $full instanceof Plan ? $full->base() : Digest::of('none');
    $run = Run::of('local', Moment::at('2026-09-30T10:00:00Z'), $base);
    $store = new ProofStoreFake();
    $store->write(Scope::branch('main'), Ledger::empty()
        ->withProof(Proof::of(
            $key instanceof Digest ? $key : Digest::of('none'),
            Path::of('src/Money.php'),
            Mutants::none(),
            $run,
        ))
        ->withProof(Proof::of(Digest::of('old'), Path::of('src/Held.php'), Mutants::none(), $run)->withInputs(heldAsNow($full))));
    $checkout = new ChangeSourceFake(
        Revision::ref('base'),
        Changes::of(Change::modified(Path::of('src/Money.php'), Lines::of(Line::of(2)))),
        [Revision::workingTree()->name() => Flows::FILES, 'base' => Flows::FILES],
    );
    $scoped = $plan($project, Mode::since('base'), Cut::exactly(1), $store, $checkout);

    expect($shards($scoped))->toEqual([1 => []])
        ->and($scoped instanceof Plan ? $scoped->considered()->proved() : $scoped)->toEqual(Units::of($money))
        ->and($scoped instanceof Plan ? $scoped->considered()->carried() : $scoped)->toEqual(Units::of($held))
        ->and($scoped instanceof Plan ? $scoped->considered()->changed() : $scoped)
        ->toEqual(Changes::of(Change::modified(Path::of('src/Money.php'), Lines::of(Line::of(2)))))
        ->and($scoped instanceof Plan ? $scoped->base() : $scoped)->toEqual($base)
        ->and($scoped instanceof Plan ? $scoped->keys()->units() : $scoped)
        ->toEqual(Paths::of(Path::of('src/Money.php')));
});

it('proves and carries a run that records every killer only from proofs whose runs recorded every killer, and says so in the plan', function () use (
    $plan,
    $recordingPlan,
    $shards,
    $makeMoney,
    $makeHeld,
): void {
    $money = $makeMoney();
    $held = $makeHeld();

    $project = Flows::project();
    $full = $plan($project, Mode::full(), Cut::exactly(1));
    $key = $full instanceof Plan ? $full->keys()->keyOf(Path::of('src/Money.php')) : $full;
    $base = $full instanceof Plan ? $full->base() : Digest::of('none');
    $store = static function (MatrixKind $recorded) use ($key, $base, $full): ProofStoreFake {
        $run = Run::of('local', Moment::at('2026-09-30T10:00:00Z'), $base)->recording($recorded);
        $store = new ProofStoreFake();
        $store->write(Scope::branch('main'), Ledger::empty()
            ->withProof(Proof::of($key instanceof Digest ? $key : Digest::of('none'), Path::of('src/Money.php'), Mutants::none(), $run))
            ->withProof(Proof::of(Digest::of('old'), Path::of('src/Held.php'), Mutants::none(), $run)->withInputs(heldAsNow($full))));

        return $store;
    };
    $checkout = static fn(): ChangeSourceFake => new ChangeSourceFake(
        Revision::ref('base'),
        Changes::of(Change::modified(Path::of('src/Money.php'), Lines::of(Line::of(2)))),
        [Revision::workingTree()->name() => Flows::FILES, 'base' => Flows::FILES],
    );
    $fromFirst = $recordingPlan($project, Mode::since('base'), MatrixKind::Full, $store(MatrixKind::FirstKiller), $checkout());
    $fromFull = $recordingPlan($project, Mode::since('base'), MatrixKind::Full, $store(MatrixKind::Full), $checkout());
    $firstFromFull = $recordingPlan($project, Mode::since('base'), MatrixKind::FirstKiller, $store(MatrixKind::Full), $checkout());

    expect($shards($fromFirst))->toEqual([1 => [$money, $held]])
        ->and($fromFirst instanceof Plan ? $fromFirst->considered()->proved() : $fromFirst)->toEqual(Units::none())
        ->and($fromFirst instanceof Plan ? $fromFirst->considered()->carried() : $fromFirst)->toEqual(Units::none())
        ->and($fromFirst instanceof Plan ? $fromFirst->briefing()->profile()->matrix() : $fromFirst)->toBe(MatrixKind::Full)
        ->and($fromFull instanceof Plan ? $fromFull->considered()->proved() : $fromFull)->toEqual(Units::of($money))
        ->and($fromFull instanceof Plan ? $fromFull->considered()->carried() : $fromFull)->toEqual(Units::of($held))
        ->and($firstFromFull instanceof Plan ? $firstFromFull->considered()->proved() : $firstFromFull)->toEqual(Units::of($money))
        ->and($firstFromFull instanceof Plan ? $firstFromFull->briefing()->profile()->matrix() : $firstFromFull)->toBe(MatrixKind::FirstKiller);
});

it('refuses a run that records every killer under a runner that cannot, and plans one that records first killers', function () use (
    $recordingPlan,
): void {
    $infection = RunnerFake::ofTheFixture()->behaving(RunnerBehaviour::standard()->stoppingAtFirstKiller(NotFull::Infection));

    expect($recordingPlan(Flows::project(), Mode::full(), MatrixKind::Full, $infection))->toEqual(CannotJudge::because(
        'A full kill matrix needs Infection to keep running after a failure, which it cannot.',
    ))->and($recordingPlan(Flows::project(), Mode::full(), MatrixKind::FirstKiller, $infection))->toBeInstanceOf(Plan::class);
});

it('cannot plan where the units cannot be found, the coverage taken or the run keyed', function (
    object $port,
    string $why,
) use ($plan): void {
    expect($plan(Flows::project(), Mode::full(), Cut::exactly(1), $port))->toEqual(CannotJudge::because($why));
})->with([
    'the units' => [
        fn(): TreeSourceFake => new TreeSourceFake(CannotJudge::because('No tree is declared.')),
        'No tree is declared.',
    ],
    'the coverage' => [
        fn(): CoverageAsked => new CoverageAsked(RunnerFake::ofTheFixture(), CannotJudge::because('The suite failed.')),
        'The suite failed.',
    ],
    'the keys' => [
        fn(): RunnerFake => RunnerFake::of(
            CannotJudge::because('The runner is not installed.'),
            Groups::of(),
            CoverageMap::of(),
            Mutants::none(),
            Paths::none(),
            Paths::none(),
            TestNames::none(),
            Paths::none(),
        ),
        'The runner is not installed.',
    ],
]);

it('cannot plan more packages than the shards asked for', function () use ($plan): void {
    $trees = Trees::of(
        Tree::at(Path::of('src'), Floor::of(50), Package::at(Path::root())),
        Tree::at(Path::of('packages/a/src'), Floor::of(50), Package::at(Path::of('packages/a'))),
    );
    $checkout = new ChangeSourceFake(Revision::ref('base'), Changes::none(), [
        Revision::workingTree()->name() => [...Flows::FILES, 'packages/a/src/Limit.php' => "<?php\n"],
    ]);

    expect($plan(Flows::project(), Mode::full(), Cut::exactly(1), new TreeSourceFake($trees), $checkout))
        ->toEqual(CannotJudge::because(
            '--shards=1 cannot hold 2 packages, because packages never share a shard. Ask for 2 shards or more.',
        ));
});

it('cannot plan a shard of a package other than the project\'s root', function () use ($plan): void {
    $trees = Trees::of(
        Tree::at(Path::of('src'), Floor::of(50), Package::at(Path::root())),
        Tree::at(Path::of('packages/a/src'), Floor::of(50), Package::at(Path::of('packages/a'))),
    );
    $checkout = new ChangeSourceFake(Revision::ref('base'), Changes::none(), [
        Revision::workingTree()->name() => [...Flows::FILES, 'packages/a/src/Limit.php' => "<?php\n"],
    ]);

    expect($plan(Flows::project(), Mode::full(), Cut::exactly(2), new TreeSourceFake($trees), $checkout))
        ->toEqual(CannotJudge::because(<<<'SAID'
            The package at packages/a has units to mutate, and the runner runs the suite of the project's root alone,
            which does not judge another package's code, so their mutants cannot be judged.
            SAID));
});

it('holds the changed lines its coverage map says no test runs', function () use ($plan): void {
    $money = Path::of('src/Money.php');
    $map = CoverageMap::of(
        CoveredLine::of($money, 2, 'MoneyTest::adds'),
        CoveredLine::of($money, 3),
        CoveredLine::of($money, 8),
    );
    $checkout = new ChangeSourceFake(
        Revision::ref('base'),
        Changes::of(Change::modified($money, Lines::of(Line::of(1), Line::of(2), Line::of(3)))),
        [Revision::workingTree()->name() => Flows::FILES, 'base' => Flows::FILES],
    );
    $planned = $plan(Flows::project(), Mode::since('base'), Cut::exactly(1), new CoverageAsked(RunnerFake::ofTheFixture(), $map), $checkout);

    expect($planned instanceof Plan ? $planned->considered()->untested() : $planned)
        ->toEqual(Changes::of(Change::modified($money, Lines::of(Line::of(3)))));
});

it('cannot plan where it cannot hand a shard its map', function () use ($plan): void {
    $project = Flows::project();
    Scratch::write($project, '.mutation-gate/coverage/shard-1/map.json.gz/blocked', '');

    expect($plan($project, Mode::full(), Cut::exactly(1)))->toEqual(CannotJudge::because(
        sprintf('%s/.mutation-gate/coverage/shard-1/map.json.gz could not be written.', $project),
    ));
});

it('cannot plan where the runner has its own ignore markers in what it would mutate, listing each', function () use (
    $plan,
): void {
    $marked = ScriptedRunner::fixture()->marking(Markers::of(
        Marker::inSource(
            Path::of('src/Money.php'),
            Line::of(9),
            '@pest-mutate-ignore',
            Enclosing::named(Path::of('src/Money.php'), 'add'),
        ),
        Marker::of('infection.json5 mutators.global-ignore', 'ignore', '{"path": "src/Held.php", "reason": "…"}'),
    ));

    expect($plan(Flows::project(), Mode::full(), Cut::exactly(1), $marked))->toEqual(CannotJudge::because(<<<'SAID'
        The runner's own ignore markers hide mutants with no reason and no end,
        so the run cannot go ahead:
          src/Money.php:9 in add(), @pest-mutate-ignore
            replaced by {"mutant": "<the id of each mutant it hides>", "reason": "<why no test can tell>"}
          infection.json5 mutators.global-ignore, ignore
            replaced by {"path": "src/Held.php", "reason": "…"}
        Replace each with its entry in ignores.entries,
        or set ignores.native: allow while the project moves them there.
        SAID));
});

it('plans with the runner\'s own markers where ignores.native allows them, or with none to find', function (
    ScriptedRunner $runner,
): void {
    $planned = Planned::from(new Planning(
        Flows::adapters(Flows::project(), [], $runner),
        Flows::settings(Ignores::allowingNativeMarkers()),
        Flows::setup(),
    )->plan(Mode::full(), CoverageRun::of(WholeSuite::tests(), Workspace::coverage()), Cut::exactly(1), MatrixKind::FirstKiller));

    expect($planned)->toBeInstanceOf(Plan::class);
})->with([
    'markers allowed' => [fn(): ScriptedRunner => ScriptedRunner::fixture()->marking(Markers::of(
        Marker::inSource(Path::of('src/Money.php'), Line::of(9), 'x', Nameless::code()),
    ))],
    'no markers' => [fn(): ScriptedRunner => ScriptedRunner::fixture()->marking(Markers::none())],
]);

it('cannot plan where the runner cannot look for its own ignore markers', function () use ($plan): void {
    $blind = ScriptedRunner::fixture()->marking(CannotJudge::because('infection.json5 cannot be read.'));

    expect($plan(Flows::project(), Mode::full(), Cut::exactly(1), $blind))
        ->toEqual(CannotJudge::because('infection.json5 cannot be read.'));
});

it('cuts to a target wall time counting the coverage run\'s tests as the opening run of each shard a runner opens', function (
    float $opening,
    int $count,
) use ($plan): void {
    $map = Flows::map()->timed(TestId::of('MoneyTest::adds'), Seconds::of($opening));
    $planned = $plan(
        Flows::project(),
        Mode::full(),
        Cut::toTarget(Seconds::of(17.0), Seconds::of(0.0), 20),
        new CoverageAsked(RunnerFake::ofTheFixture()->behaving(RunnerBehaviour::standard()->openingEachShard()), $map),
        new CostModelFake(Seconds::of(8.0)),
    );

    expect($planned instanceof Plan ? count($planned) : $planned)->toBe($count);
})->with([
    'an opening run that leaves room for every unit in one shard' => [0.0, 1],
    'an opening run that leaves room for one unit a shard' => [2.0, 2],
    'an opening run that would leave each shard less than twice its own cost' => [5.0, 1],
]);

it('keys the project\'s coverage entries once a plan, for measuring against the kept map and for the map it hands on', function () use (
    $plan,
): void {
    $store = new ProofStoreFake();
    $kept = CoverageMapFile::encode(Flows::map(), MeasuredAt::of(Revision::ref(Flows::HEAD), dirty: false), EntryKeys::none());
    $store->keep(Scope::branch('main'), Companion::Coverage, Contents::of($kept));
    $runner = ScriptedRunner::fixture();

    $planned = $plan(Flows::project(), Mode::full(), Cut::exactly(1), $runner, $store);

    // ADR-0198: the digest of the run's inputs reads the runner's identity once more.
    expect($planned)->toBeInstanceOf(Plan::class)
        ->and($runner->identified())->toHaveCount(5);
});

it('briefs a plan measured against the map its own scope keeps as such, and one measured against the default branch\'s as not', function (
    bool $own,
) use ($plan): void {
    $project = Flows::project();
    $files = [...Flows::FILES, 'tests/HeldTest.php' => "<?php\n\nit('doubles', fn () => expect(2)->toBe(2));\n"];
    Scratch::write($project, 'tests/HeldTest.php', $files['tests/HeldTest.php']);
    $checkout = new ChangeSourceFake(Revision::ref(Flows::HEAD), Changes::none(), [
        Revision::workingTree()->name() => $files,
        Flows::HEAD => $files,
    ]);
    $store = new ProofStoreFake();
    $adapters = Flows::adapters($project, [], $store, $checkout);
    $kept = new KeptCoverage($adapters, Flows::settings(), Flows::setup());
    $keys = CoverageEntries::keysOver($kept->entries(Inventory::of($adapters, Flows::settings())), Flows::map());
    $bytes = CoverageMapFile::encode(
        Flows::map(),
        MeasuredAt::of(Revision::ref(Flows::HEAD), dirty: false),
        $keys instanceof EntryKeys ? $keys : EntryKeys::none(),
    );
    $store->keep($own ? Scope::branch('feature') : Scope::branch('main'), Companion::Coverage, Contents::of($bytes));

    $on = new CiPlanFake(RunOn::at(Scope::branch('feature'), Scope::branch('main')));
    $planned = $plan($project, Mode::full(), Cut::exactly(1), $store, $checkout, $on);

    expect($planned instanceof Plan ? $planned->briefing()->inputs()->isOnOwnScopeCoverage() : $planned)->toBe($own);
})->with(['its own scope\'s map' => [true], 'the default branch\'s map' => [false]]);

it('proves a unit by the proof outbreak serve keeps under its key where no ledger holds one', function () use ($makeMoney): void {
    $project = Flows::project();
    $first = Planned::from(new Planning(Flows::adapters($project), Flows::settings(), Flows::setup())
        ->plan(Mode::full(), CoverageRun::of(WholeSuite::tests(), Workspace::coverage()), Cut::exactly(1), MatrixKind::FirstKiller));
    $key = $first instanceof Plan ? $first->keys()->keyOf(Path::of('src/Money.php')) : $first;
    $state = KeepsProofsFake::running();
    $run = Run::of('kept', Instant::at(new DateTimeImmutable('2026-11-01T00:00:00Z')), $first instanceof Plan ? $first->base() : Digest::sha256Of('base'));
    $state->kept($key instanceof Digest ? [$key->value() => ProofEntry::text(Proof::of($key, Path::of('src/Money.php'), Mutants::none(), $run))] : []);
    $engine = Outbreak::at(OutbreakStandIn::answering('{"outbreak":1,"vouched":true}')->binary(), $project)->servedBy(new ServedStateFake($state));

    $planned = Planned::from(new Planning(Flows::adapters($project, [], $engine), Flows::settings(), Flows::setup())
        ->plan(Mode::full(), CoverageRun::of(WholeSuite::tests(), Workspace::coverage()), Cut::exactly(1), MatrixKind::FirstKiller));

    expect($key)->toBeInstanceOf(Digest::class)
        ->and($planned instanceof Plan ? [...$planned->considered()->proved()] : $planned)->toEqual([$makeMoney()]);
});

it('carries how its jobs stop from the cut through the plan file to each job\'s stop and to the second wave', function (
    int $pool,
    int $count,
    bool $ownTail,
) use ($coverage): void {
    $settings = Flows::settings(ConfiguredShards::max($pool));
    $map = Flows::map()->timed(TestId::of('MoneyTest::adds'), Seconds::of(2.0));
    $planned = Planned::from(new Planning(
        Flows::adapters(
            Flows::project(),
            [],
            new CoverageAsked(RunnerFake::ofTheFixture()->behaving(RunnerBehaviour::standard()->openingEachShard()), $map),
            new CostModelFake(Seconds::of(8.0)),
        ),
        $settings,
        Flows::setup(),
    )->plan(Mode::full(), $coverage(), Cut::toTarget(Seconds::of(17.0), Seconds::of(0.0), 20), MatrixKind::FirstKiller));
    $written = $planned instanceof Plan ? PlanFile::encode($planned) : '';
    $read = PlanFile::decode($written);
    $learned = $read instanceof Plan ? $read->briefing()->learned() : null;
    $now = new DateTimeImmutable('2026-11-21T12:00:00Z');
    $left = [];

    foreach ([1, 2, 3] as $at) {
        $file = sprintf('src/S%d.php', $at);
        $left[] = [LeftMutant::of(MutantId::hash(Path::of($file), 'Minus', 'a', $at), 'Minus', Path::of($file)), [sprintf('T%d', $at)], LeftForks::atKiller(0.0)];
    }

    $shares = $learned instanceof PlanLearned ? SecondWave::cut(
        Digest::sha256Of('plan'),
        [1 => $left],
        ['T1' => 900.0, 'T2' => 900.0, 'T3' => 900.0],
        [1 => Seconds::of(60.0)],
        $learned,
        $settings->shards(),
        StreamWall::of(1),
    )->ofShard(ShardId::of(1)) : [];
    $fields = Decoded::keys($written);

    expect($planned instanceof Plan ? count($planned) : $planned)->toBe($count)
        ->and($fields)->toContain('tailLimit', 'tailPool')
        ->and(Decoded::at($written, 'tailPool'))->toBe($pool)
        ->and(in_array('ownTail', $fields, strict: true))->toBe($ownTail)
        ->and($learned?->tail()->runs())->toBe($ownTail)
        ->and($learned instanceof PlanLearned ? ShardDeadline::of($settings, $learned, Variables::of([]), $now)->deadline() : null)
        ->toEqual($learned instanceof PlanLearned ? Deadline::after($now, $learned->stop($settings->shards())) : null)
        ->and($learned instanceof PlanLearned ? $learned->stop($settings->shards())->seconds() > 3600.0 : 0.0)->toBe($ownTail)
        ->and(count($shares) <= $pool)->toBeTrue()
        ->and(array_values(array_unique(array_map(static fn(LeftoverShare $share): bool => $share->runsItsTail(), $shares))))
        ->toBe([true]);
})->with([
    'two shards at the target over a pool of one: one shard running its own tail' => [1, 1, true],
    'two shards at the target within a pool of two: each stopping at its target' => [2, 2, false],
]);
