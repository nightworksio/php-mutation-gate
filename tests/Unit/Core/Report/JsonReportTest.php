<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\Cost\Cost;
use NightWorksIO\MutationGate\Core\Cost\Rate;
use NightWorksIO\MutationGate\Core\Cost\RoutedMutant;
use NightWorksIO\MutationGate\Core\Cost\RunAccount;
use NightWorksIO\MutationGate\Core\Cost\RunSpend;
use NightWorksIO\MutationGate\Core\Cost\RunTime;
use NightWorksIO\MutationGate\Core\Cost\RunTimings;
use NightWorksIO\MutationGate\Core\Cost\Savings;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Lines;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Matrix\KillMatrix;
use NightWorksIO\MutationGate\Core\Matrix\MatrixKind;
use NightWorksIO\MutationGate\Core\Mutant\Location;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\Mutation;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\Unreported;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Plan\StandsBecause;
use NightWorksIO\MutationGate\Core\Plan\Unchanged;
use NightWorksIO\MutationGate\Core\Proof\JudgingRun;
use NightWorksIO\MutationGate\Core\Proof\Passed;
use NightWorksIO\MutationGate\Core\Reach\Packages;
use NightWorksIO\MutationGate\Core\Reach\Reach;
use NightWorksIO\MutationGate\Core\Report\JsonReport;
use NightWorksIO\MutationGate\Core\Runner\Identity;
use NightWorksIO\MutationGate\Core\Runner\ProcessCount;
use NightWorksIO\MutationGate\Core\Runner\Uncovered;
use NightWorksIO\MutationGate\Core\Runner\Version;
use NightWorksIO\MutationGate\Core\Runner\Versions;
use NightWorksIO\MutationGate\Core\Score\Floor;
use NightWorksIO\MutationGate\Core\Score\Percentage;
use NightWorksIO\MutationGate\Core\Score\Unrecorded;
use NightWorksIO\MutationGate\Core\Test\DeclaredSuite;
use NightWorksIO\MutationGate\Core\Test\DeclaredSuites;
use NightWorksIO\MutationGate\Core\Test\Filter;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Time\Instant;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Tree\Package;
use NightWorksIO\MutationGate\Core\Tree\Tree;
use NightWorksIO\MutationGate\Core\Tree\Trees;
use NightWorksIO\MutationGate\Core\Unit\Unit;
use NightWorksIO\MutationGate\Core\Verdict\JudgedMutant;
use NightWorksIO\MutationGate\Core\Verdict\JudgedMutants;
use NightWorksIO\MutationGate\Core\Verdict\JudgedUnit;
use NightWorksIO\MutationGate\Core\Verdict\JudgedUnits;
use NightWorksIO\MutationGate\Core\Verdict\MutantJudgement;
use NightWorksIO\MutationGate\Core\Verdict\Origin;
use NightWorksIO\MutationGate\Core\Verdict\Provenance;
use NightWorksIO\MutationGate\Core\Verdict\Survivors;
use NightWorksIO\MutationGate\Core\Verdict\TreeVerdict;
use NightWorksIO\MutationGate\Core\Verdict\TreeVerdicts;
use NightWorksIO\MutationGate\Core\Verdict\Verdict;
use NightWorksIO\MutationGate\Tests\Support\Clustered;
use NightWorksIO\MutationGate\Tests\Support\CostReports;
use NightWorksIO\MutationGate\Tests\Support\Decoded;
use NightWorksIO\MutationGate\Tests\Support\Killings;
use NightWorksIO\MutationGate\Tests\Support\Owners;
use NightWorksIO\MutationGate\Tests\Support\PruningCases;
use NightWorksIO\MutationGate\Tests\Support\Removing;
use NightWorksIO\MutationGate\Tests\Support\Sampled;
use NightWorksIO\MutationGate\Tests\Support\Schema;
use NightWorksIO\MutationGate\Tests\Support\Secured;
use NightWorksIO\MutationGate\Tests\Support\Verdicts;

it('writes everything in the verdict, and what the committed schema describes', function (string $verdict): void {
    $json = JsonReport::encode(Verdicts::named($verdict));

    expect(Schema::errors($json, Schema::at('resources/report.schema.json')))->toBe([]);
})->with(['failing', 'passing', 'empty', 'with a matrix', 'cannot judge', 'proved', 'clustered', 'secured', 'suited', 'unplaced', 'sampled', 'owned']);

it('writes a sampled run\'s sample, and each tree\'s estimate, and neither for a run judged whole', function (): void {
    $report = JsonReport::encode(Sampled::verdict(Floor::of(80)));
    $whole = JsonReport::encode(Verdicts::passing());

    expect(Decoded::at($report, 'sample'))->toBe(['seed' => 'a1b2c3', 'confidence' => 95, 'margin' => 2.0])
        ->and(Decoded::at($report, 'trees', 0, 'estimate'))->toBe([
            'score' => 75.55,
            'lower' => 60.7,
            'upper' => 85.26,
            'confidence' => 95,
            'units' => ['sampled' => 3, 'exact' => 5, 'total' => 15],
        ])
        ->and(Decoded::at($report, 'trees', 0, 'judgement'))->toBe('undecided')
        ->and($whole)->not->toContain('"sample"')
        ->and($whole)->not->toContain('"estimate"');
});

it('writes what each suite alone kills, whether it is exact, and why the scores are lower bounds where they are', function (MatrixKind $kind, string $said): void {
    $report = JsonReport::encode(Killings::suited($kind));
    $exact = $kind === MatrixKind::Full;

    expect(Decoded::at($report, 'suites'))->toBe([
        ['name' => 'unit', 'covered' => 3, 'killed' => 2, 'score' => 66.66, 'exact' => $exact, 'said' => sprintf('unit alone kills %s66.66%% of the 3 mutants its tests cover.', $said)],
        ['name' => 'feature', 'covered' => 2, 'killed' => 1, 'score' => 50.0, 'exact' => $exact, 'said' => sprintf('feature alone kills %s50.00%% of the 2 mutants its tests cover.', $said)],
    ])
        ->and(json_decode($report, associative: true))->not->toHaveKey('suitesUnscored')
        ->and(Decoded::at($report, 'suitesLowerBound'))->toBe($exact ? null : 'Each is a lower bound, from first killers: `vendor/bin/mutation-gate run --kill-matrix=full` makes it exact.');
})->with([[MatrixKind::FirstKiller, 'at least '], [MatrixKind::Full, '']]);

it('writes no suite, with why, where the runner named no test, and none where the config declares none', function (): void {
    $unplaced = JsonReport::encode(Killings::unplaced());
    $undeclared = JsonReport::encode(Verdicts::failing());
    $verdict = Killings::unplaced();
    $alone = JsonReport::encode($verdict->withMatrix(KillMatrix::of(MatrixKind::FirstKiller, $verdict->matrix()->coverage())
        ->grouping(DeclaredSuites::of(DeclaredSuite::named('unit', Paths::none(), Paths::none())))));

    expect(Decoded::at($unplaced, 'suites'))->toBe([])
        ->and(Decoded::at($unplaced, 'suitesUnscored'))->toBe('The runner named no test, so no suite can be scored.')
        ->and(Decoded::at($alone, 'suitesUnscored'))->toBe('The runner named no test, so no suite can be scored.')
        ->and(Decoded::at($undeclared, 'suites'))->toBe([])
        ->and(json_decode($undeclared, associative: true))->not->toHaveKey('suitesUnscored');
});

it('says the run cannot judge, and why', function (): void {
    $report = JsonReport::encode(Verdicts::named('cannot judge'));

    expect(Decoded::at($report, 'judgement'))->toBe('cannot-judge')
        ->and(Decoded::at($report, 'cannotJudge'))->toBe([Verdicts::UNJUDGED]);
});

it('lists the tests once, and points each mutant at those that cover and killed it', function (): void {
    $report = JsonReport::encode(Verdicts::named('with a matrix'));

    expect(Decoded::at($report, 'matrix'))->toBe('first-killer')
        ->and(Decoded::at($report, 'tests'))->toBe([
            ['id' => 'MoneyTest::fits', 'name' => 'tests/Unit/MoneyTest.php::it fits', 'file' => 'tests/Unit/MoneyTest.php', 'seconds' => 0.25],
            ['id' => 'MoneyTest::refuses', 'name' => 'tests/Unit/MoneyTest.php::it fits with data set "over"', 'file' => 'tests/Unit/MoneyTest.php', 'row' => '"over"'],
            ['id' => 'PriceTest::adds', 'name' => 'PriceTest::adds'],
        ])
        ->and(Decoded::at($report, 'mutants', 0))->toMatchArray(['coveredBy' => [0, 1, 2], 'killedBy' => []])
        ->and(Decoded::at($report, 'mutants', 1))->toMatchArray(['coveredBy' => [0, 2], 'killedBy' => [0]])
        ->and(Decoded::at($report, 'mutants', 2))->toMatchArray(['coveredBy' => [], 'killedBy' => []])
        ->and(Decoded::at($report, 'mutants', 1))->not->toHaveKey('judgedBy')
        ->and(Decoded::at($report, 'mutants', 2))->not->toHaveKey('judgedBy');
});

it('knows the killers each record names where the run gave no matrix', function (): void {
    $report = JsonReport::encode(Verdicts::failing());

    expect(Decoded::at($report, 'matrix'))->toBe('first-killer')
        ->and(Decoded::at($report, 'tests'))->toBe([['id' => 'MoneyTest::fits', 'name' => 'MoneyTest::fits']])
        ->and(Decoded::at($report, 'mutants', 1))->toMatchArray(['coveredBy' => [0], 'killedBy' => [0]]);
});

it('writes the verdict, the project and each tree', function (): void {
    $report = JsonReport::encode(Verdicts::failing());

    expect(Decoded::at($report))->toMatchArray([
        'format' => 2,
        'judgement' => 'failed',
        'cutShort' => false,
        'uncovered' => 'count',
        'score' => 44.44,
        'reach' => ['src/Money.php changed, so it is reached.'],
        'warnings' => ['src/Kernel.php is run by 412 of 430 tests and nothing holds it.'],
        'failures' => ['The ignore of 3f9a1c2b7d04 matched no mutant. Remove it.'],
        'cannotJudge' => [],
    ])
        ->and(Decoded::at($report, 'counts'))->toBe([
            'killed' => 1, 'killed-by-static-analysis' => 1, 'errored' => 1, 'killed-by-timeout' => 1, 'killed-by-memory-cap' => 0,
            'survived' => 1, 'uncovered' => 1, 'unjudged' => 1, 'flaky' => 1, 'too-slow-to-judge' => 1, 'too-heavy-to-judge' => 0, 'ignored' => 1, 'ignored-by-marker' => 1,
            'equivalent' => 1, 'fails-unmutated' => 0,
        ])
        ->and(Decoded::at($report, 'trees', 0))->toMatchArray([
            'path' => 'src',
            'package' => '.',
            'declared' => 80.0,
            'baseline' => 75.5,
            'floor' => 80.0,
            'score' => 44.44,
            'base' => 46.94,
            'judgement' => 'failed',
            'units' => [
                ['path' => 'src/Money.php', 'origin' => 'run'],
                ['path' => 'src/Order.php', 'origin' => 'proved'],
                ['path' => 'src/Log.php', 'group' => 'holds:src/Log.php', 'origin' => 'carried'],
            ],
        ])
        ->and(Decoded::at($report, 'trees', 0, 'said'))->toBe('src scores 44.44%, below its floor of 80.00%. That is -2.50 against the base.')
        ->and(Decoded::at($report, 'trees', 0))->not->toHaveKey('raised')
        ->and(Decoded::at($report, 'trees', 0, 'mutants'))->toHaveCount(12)
        ->and(Decoded::at($report, 'trees', 1))->toMatchArray(['path' => 'app/Legacy', 'exempt' => 'Replaced by the new billing module', 'judgement' => 'exempt'])
        ->and(Decoded::at($report, 'trees', 1))->not->toHaveKeys(['declared', 'baseline', 'floor', 'score', 'base'])
        ->and(Decoded::at($report, 'trees', 2))->toMatchArray(['path' => 'src/Empty', 'floor' => 90.0, 'judgement' => 'nothing-to-mutate'])
        ->and(Decoded::at($report, 'trees', 2))->not->toHaveKey('score')
        ->and(Decoded::at($report, 'newCode'))->toBe([[
            'package' => '.',
            'floor' => 100.0,
            'score' => 0.0,
            'judgement' => 'failed',
            'said' => 'New code scores 0.00%, below its floor of 100.00%.',
            'counts' => [
                'killed' => 0, 'killed-by-static-analysis' => 0, 'errored' => 0, 'killed-by-timeout' => 0, 'killed-by-memory-cap' => 0,
                'survived' => 1, 'uncovered' => 0, 'unjudged' => 0, 'flaky' => 0, 'too-slow-to-judge' => 0, 'too-heavy-to-judge' => 0, 'ignored' => 0, 'ignored-by-marker' => 0,
                'equivalent' => 0, 'fails-unmutated' => 0,
            ],
            'mutants' => [Verdicts::survivor()->mutant()->id()->value()],
        ]]);
});

it('writes the rejection of a mutant a static analyser killed, with the file its finding sits in, and none of any other', function (): void {
    $report = JsonReport::encode(Verdicts::failing());

    expect(Decoded::at($report, 'mutants', 11))->toMatchArray([
        'id' => Verdicts::rejected()->id()->value(),
        'status' => 'killed-by-static-analysis',
        'judgement' => 'killed-by-static-analysis',
        'rejection' => [
            'analyser' => 'phpstan',
            'file' => 'src/Log.php',
            'code' => 'return.type',
            'message' => 'Method Log::id() should return string but returns int.',
        ],
    ])
        ->and(Decoded::at($report, 'mutants', 1))->not->toHaveKey('rejection');
});

it('writes every mutant once, with its judgement, hint, and reproduce and explain commands', function (): void {
    $report = JsonReport::encode(Verdicts::failing());
    $survivor = Verdicts::survivor();
    $id = $survivor->mutant()->id()->value();

    expect(Decoded::at($report, 'mutants'))->toHaveCount(12)
        ->and(Decoded::at($report, 'mutants', 0))->toBe([
            'id' => $id,
            'file' => 'src/Money.php',
            'line' => 7,
            'end' => 7,
            'mutator' => Verdicts::LESS,
            'family' => 'boundary',
            'diff' => Verdicts::BOUNDARY,
            'status' => 'survived',
            'judgement' => 'survived',
            'changedLine' => true,
            'coveredBy' => [],
            'judgedBy' => [0],
            'killedBy' => [],
            'hint' => $survivor->hint()->text(),
            'reproduce' => sprintf('vendor/bin/mutation-gate reproduce %s', $id),
            'explain' => sprintf('vendor/bin/mutation-gate explain %s', $id),
        ])
        ->and(Decoded::at($report, 'mutants', 4))->toMatchArray(['judgement' => 'unjudged', 'reason' => 'The run\'s budget ran out before it.'])
        ->and(Decoded::at($report, 'mutants', 5))->toMatchArray(['judgement' => 'too-slow-to-judge', 'limit' => 5.0])
        ->and(Decoded::at($report, 'mutants', 7))->toMatchArray(['judgement' => 'ignored', 'reason' => 'Logging is asserted in the integration suite'])
        ->and(Decoded::at($report, 'mutants', 10))->toMatchArray(['status' => 'survived', 'judgement' => 'equivalent']);
});

it('writes a run cut short, a unit a filter holds, the seconds a mutant ran and the floor a tree raises', function (): void {
    $mutant = Mutant::of(
        MutantId::hash(Path::of('src/Money.php'), 'TrueValue', '', 0),
        '1',
        Location::of(Path::of('src/Money.php'), Line::of(9), Unreported::line()),
        Mutation::of('TrueValue', MutatorFamily::Literal, ''),
        MutantStatus::Killed,
        Seconds::of(0.25),
    );
    $tree = TreeVerdict::judged(
        Tree::at(Path::of('src'), Floor::of(80), Package::at(Path::root())),
        Unrecorded::floor(),
        JudgedUnits::of(JudgedUnit::of(Unit::held(Path::of('src/Money.php'), Filter::matching('MoneyTest')), Origin::Run)),
        JudgedMutants::of(JudgedMutant::of($mutant, MutantJudgement::Killed)),
        Uncovered::Exclude,
    );
    $report = JsonReport::encode(Verdict::of(TreeVerdicts::of($tree))->cutShort());

    expect(Decoded::at($report))->toMatchArray(['cutShort' => true, 'uncovered' => 'exclude'])
        ->and(Decoded::at($report, 'trees', 0))->toMatchArray([
            'raised' => 100.0,
            'units' => [['path' => 'src/Money.php', 'filter' => 'MoneyTest', 'origin' => 'run']],
        ])
        ->and(Decoded::at($report, 'trees', 0))->not->toHaveKey('baseline')
        ->and(Decoded::at($report, 'mutants', 0))->toMatchArray(['seconds' => 0.25])
        ->and(Decoded::at($report, 'mutants', 0))->not->toHaveKeys(['end', 'limit', 'reason']);
});

it('writes the run\'s timings, what it cost and what it saved, each in the shape the schema holds it to', function (): void {
    $report = JsonReport::encode(Verdicts::named('accounted'));

    expect(Schema::errors($report, Schema::at('resources/report.schema.json')))->toBe([])
        ->and(Decoded::at($report, 'run'))->toBe([
            'id' => 'github:12345/1',
            'traceId' => '9b2d6cafc59d87d7a027463ce78b2d84',
            'phases' => [
                'plan' => ['start' => '2026-09-30T11:50:00Z', 'seconds' => 40.0],
                'verdict' => ['start' => '2026-09-30T11:55:10Z', 'seconds' => 30.0],
            ],
            'shards' => [
                ['shard' => 1, 'start' => '2026-09-30T11:51:00Z', 'seconds' => 220.0, 'steps' => [
                    ['step' => 'coverage', 'since' => 0.0, 'seconds' => 20.0],
                    ['step' => 'mutation', 'since' => 20.0, 'seconds' => 200.0, 'count' => 40],
                ]],
                ['shard' => 2, 'start' => '2026-09-30T11:51:05Z', 'seconds' => 205.0, 'steps' => [
                    ['step' => 'coverage', 'since' => 0.0, 'seconds' => 25.0],
                    ['step' => 'mutation', 'since' => 25.0, 'seconds' => 180.0, 'count' => 36],
                ]],
            ],
            'units' => ['run' => 1, 'proved' => 1, 'carried' => 1],
            'wallSeconds' => 360.0,
            'runnerSeconds' => 840.0,
            'measured' => true,
        ])
        ->and(Decoded::at($report, 'cost'))->toBe([
            'planned' => ['wallSeconds' => 420.0, 'runnerSeconds' => 900.0],
            'measured' => ['wallSeconds' => 360.0, 'runnerSeconds' => 840.0],
            'spared' => ['seconds' => 2460.0],
            'setupEstimated' => false,
        ])
        ->and(Decoded::at($report, 'savings'))->toBe([
            'fullRun' => ['seconds' => 6060.0, 'measuredPercent' => 94],
            'saved' => ['reachSeconds' => 4800.0, 'proofsSeconds' => 420.0],
            'sharding' => ['waitSavedSeconds' => 2280.0, 'setupSeconds' => 180.0],
        ]);
});

it('writes where the run\'s minutes went, in the shape the schema holds it to, and nothing of it where the run gave none', function (): void {
    $verdict = Verdicts::failing();
    $sample = CostReports::sample();
    $report = JsonReport::encode($verdict->withAccount($verdict->account()->withTimings(
        CostReports::timings()->withReport($sample),
    )));
    $mutant = [...$sample->mutants()][0]->mutant();

    expect(Schema::errors($report, Schema::at('resources/report.schema.json')))->toBe([])
        ->and(Decoded::at($report, 'costReport'))->toBe([
            'forkFloorSeconds' => 0.03,
            'routes' => [
                ['route' => 'stream first pass', 'mutants' => 1, 'seconds' => 30.0, 'coreSeconds' => 120.0, 'coreSecondsPerMutant' => 120.0],
                ['route' => 'stream second pass', 'mutants' => 1, 'seconds' => 20.0, 'coreSeconds' => 80.0, 'coreSecondsPerMutant' => 80.0],
                ['route' => 'fresh run', 'mutants' => 0, 'seconds' => 15.0, 'coreSeconds' => 30.0],
                ['route' => 'own run', 'mutants' => 1, 'seconds' => 60.0, 'coreSeconds' => 180.0, 'coreSecondsPerMutant' => 180.0],
                ['route' => 'static check', 'mutants' => 1, 'seconds' => 5.0, 'coreSeconds' => 20.0, 'coreSecondsPerMutant' => 20.0],
            ],
            'outsideRoutesSeconds' => 20.0,
            'mutants' => [
                ['id' => $mutant->id()->value(), 'file' => 'src/Money.php', 'line' => 9, 'mutator' => 'LessThan', 'seconds' => 2.0, 'route' => 'stream second pass'],
                ['id' => [...$sample->mutants()][1]->mutant()->id()->value(), 'file' => 'src/Money.php', 'line' => 11, 'mutator' => 'LessThan', 'seconds' => 1.0, 'route' => 'static check'],
            ],
            'tests' => [
                ['test' => 'PriceTest::adds', 'ownSeconds' => 2.0, 'mutants' => 2, 'atMostSeconds' => 4.0],
                ['test' => 'MoneyTest::fits', 'ownSeconds' => 0.25, 'mutants' => 3, 'atMostSeconds' => 0.75],
            ],
            'wallSeconds' => 200.0,
            'runnerSeconds' => 400.0,
            'jobs' => 5,
            'rounds' => 2,
            'unjudged' => 1,
            'coreSeconds' => 1_000.0,
            'suiteSeconds' => 2.25,
            'suiteMultiple' => 1_000.0 / 2.25,
        ])
        ->and(JsonReport::encode(Verdicts::named('accounted')))->not->toContain('costReport');
});

it('writes a costly mutant no route ran with no route, and a report whose map timed no test with no multiple', function (): void {
    $verdict = Verdicts::failing();
    $bare = RunSpend::report(
        [],
        [RoutedMutant::of(CostReports::mutant(3, MutantStatus::Killed, Seconds::of(1.0)), NotGiven::value())],
        CostReports::timings(),
        JudgedMutants::none(),
        CoverageMap::of(),
        ProcessCount::of(1),
        1,
    );
    $report = JsonReport::encode($verdict->withAccount($verdict->account()->withTimings(
        CostReports::timings()->withReport($bare),
    )));

    expect(Schema::errors($report, Schema::at('resources/report.schema.json')))->toBe([])
        ->and(Decoded::at($report, 'costReport', 'mutants', 0))->toBe([
            'id' => [...$bare->mutants()][0]->mutant()->id()->value(),
            'file' => 'src/Money.php',
            'line' => 3,
            'mutator' => 'LessThan',
            'seconds' => 1.0,
        ])
        ->and(Decoded::at($report, 'costReport', 'suiteMultiple'))->toBeNull()
        ->and(Decoded::at($report, 'costReport', 'suiteSeconds'))->toBe(0.0);
});

it('prices each cost where the team gives a rate, and says a timed run with no history has none', function (): void {
    $account = Verdicts::account();
    $cost = $account->cost();
    $priced = $cost instanceof Cost ? $account->withCost($cost->pricedAt(Rate::perMinute(0.5, 'EUR'))) : $account;
    $timings = $account->timings();
    $unsaved = $timings instanceof RunTimings ? RunAccount::none()->withTimings($timings->withShard(Verdicts::shard())) : $account;
    $report = JsonReport::encode(Verdicts::failing()->withAccount($priced));
    $bare = JsonReport::encode(Verdicts::failing()->withAccount($unsaved));

    expect(Schema::errors($report, Schema::at('resources/report.schema.json')))->toBe([])
        ->and(Decoded::at($report, 'cost'))->toBe([
            'planned' => ['wallSeconds' => 420.0, 'runnerSeconds' => 900.0, 'price' => ['amount' => 7.5, 'currency' => 'EUR']],
            'measured' => ['wallSeconds' => 360.0, 'runnerSeconds' => 840.0, 'price' => ['amount' => 7.0, 'currency' => 'EUR']],
            'spared' => ['seconds' => 2460.0, 'price' => ['amount' => 20.5, 'currency' => 'EUR']],
            'setupEstimated' => false,
            'perRunnerMinute' => ['amount' => 0.5, 'currency' => 'EUR'],
        ])
        ->and(Schema::errors($bare, Schema::at('resources/report.schema.json')))->toBe([])
        ->and(Decoded::at($bare, 'savings'))->toBe(['noHistory' => true])
        ->and(Decoded::at($bare))->not->toHaveKey('cost')
        ->and(Decoded::at(JsonReport::encode(Verdicts::failing())))->not->toHaveKeys(['run', 'cost', 'savings']);
});

it('writes each mutator pruning left out, with its window and the last mutant it let through, and nothing where it pruned nothing', function (): void {
    $report = JsonReport::encode(Verdicts::failing()->withAccount(Verdicts::account()->withPruning(PruningCases::account())));

    expect(Schema::errors($report, Schema::at('resources/report.schema.json')))->toBe([])
        ->and(Decoded::at($report, 'pruning'))->toBe([
            'mutators' => [
                ['name' => 'Minus', 'window' => 2],
                ['name' => 'Plus', 'window' => 2, 'lastSurvivor' => 'Plus-9'],
            ],
            'units' => 1,
            'carried' => 3,
            'auditSeconds' => 604_800.0,
            'savedSeconds' => 120.0,
        ])
        ->and(Decoded::at(JsonReport::encode(Verdicts::named('accounted'))))->not->toHaveKey('pruning');
});

it('leaves out the phases no one timed, and the sharding of an unsharded run', function (): void {
    $timings = RunTimings::of('local', RunTime::estimated(Seconds::of(10.0), Seconds::of(70.0)));
    $savings = Savings::of(Seconds::of(100.0), Percentage::of(Floor::of(50)), Seconds::of(10.0), Seconds::of(20.0));
    $report = JsonReport::encode(Verdicts::failing()->withAccount(RunAccount::none()->withTimings($timings)->withSavings($savings)));

    expect($report)->toContain('"phases": {}')
        ->and(Decoded::at($report, 'run', 'measured'))->toBeFalse()
        ->and(Decoded::at($report, 'savings'))->not->toHaveKey('sharding')
        ->and(Schema::errors($report, Schema::at('resources/report.schema.json')))->toBe([]);
});

it('writes a kill a ledger proved with no family or diff, which the ledger does not keep', function (): void {
    $report = JsonReport::encode(Verdicts::named('proved'));
    $kill = Verdicts::provedKill()->mutant();

    expect(Decoded::at($report, 'mutants'))->toHaveCount(2)
        ->and(Decoded::at($report, 'mutants', 0))->toHaveKeys(['family', 'diff'])
        ->and(Decoded::at($report, 'mutants', 1))->toMatchArray([
            'id' => $kill->id()->value(),
            'file' => 'src/Money.php',
            'line' => 9,
            'mutator' => 'TrueValue',
            'status' => 'killed',
            'judgement' => 'killed',
        ])
        ->and(Decoded::at($report, 'mutants', 1))->not->toHaveKeys(['family', 'diff', 'end', 'seconds', 'limit', 'reason'])
        ->and(Decoded::at($report, 'mutants', 1, 'killedBy'))->toBe([0])
        ->and(Decoded::at($report, 'tests', 0, 'id'))->toBe('MoneyTest::fits');
});

it('lists each cluster with its kind, members and representative, and names the cluster each member is in', function (): void {
    $verdict = Clustered::verdict();
    [$expression, $gap] = iterator_to_array($verdict->trees()->clusters(), preserve_keys: false);
    $ids = static fn(Survivors $mutants): array => array_map(static fn(JudgedMutant $judged): string => $judged->mutant()->id()->value(), [...$mutants]);
    $report = JsonReport::encode($verdict);

    expect(Decoded::at($report, 'clusters'))->toBe([
        ['id' => $expression->id()->value(), 'kind' => 'expression', 'members' => $ids($expression->members()), 'representative' => $expression->representative()->mutant()->id()->value()],
        ['id' => $gap->id()->value(), 'kind' => 'gap', 'members' => $ids($gap->members()), 'representative' => $gap->representative()->mutant()->id()->value()],
    ])
        ->and(Decoded::at($report, 'mutants', 0, 'cluster'))->toBe($expression->id()->value())
        ->and(Decoded::at($report, 'mutants', 6, 'cluster'))->toBe($gap->id()->value())
        ->and(Decoded::at($report, 'mutants', 3))->not->toHaveKey('cluster')
        ->and(Decoded::at(JsonReport::encode(Verdicts::failing()), 'clusters'))->toBe([]);
});

it('marks the removal whose callee may be deleted, and no other mutant, as the schema describes', function (): void {
    $json = JsonReport::encode(Removing::verdict());
    $decoded = json_decode($json, associative: true);
    $removable = [];

    foreach (is_array($decoded) && is_array($decoded['mutants']) ? $decoded['mutants'] : [] as $mutant) {
        $removable[] = is_array($mutant) && array_key_exists('removable', $mutant) ? $mutant['removable'] : 'absent';
    }

    expect(Schema::errors($json, Schema::at('resources/report.schema.json')))->toBe([])
        ->and($removable)->toBe([true, 'absent', 'absent', 'absent', 'absent', 'absent', 'absent', 'absent']);
});

it('writes each package\'s security set, with its floors, score, judgement, counts and mutants', function (): void {
    $report = JsonReport::encode(Verdicts::secured());
    $security = Decoded::at($report, 'security');

    expect(is_array($security) ? count($security) : $security)->toBe(2)
        ->and(Decoded::at($report, 'security', 0))->toBe([
            'package' => '.',
            'declared' => 100.0,
            'floor' => 100.0,
            'score' => 0.0,
            'judgement' => 'failed',
            'said' => 'Security scores 0.00%, below its floor of 100.00%.',
            'counts' => Decoded::at($report, 'security', 0, 'counts'),
            'mutants' => [Secured::mutant(MutantJudgement::Survived, 3)->mutant()->id()->value()],
        ])
        ->and(Decoded::at($report, 'security', 1, 'baseline'))->toBe(50.0)
        ->and(Decoded::at($report, 'security', 1, 'raised'))->toBe(100.0)
        ->and(Decoded::at($report, 'security', 1, 'judgement'))->toBe('passed')
        ->and(Decoded::at(JsonReport::encode(Verdicts::failing()), 'security'))->toBe([]);
});

/**
 * The report of this many survivors, each in a file of its own, covered and
 * judged by the same twenty of fifty tests, whose ids are this long.
 */
function jsonReportOfSize(int $mutants, int $idLength): string
{
    $tests = array_map(
        static fn(int $at): TestId => TestId::of(str_pad(sprintf('Tests\Case%dTest::', $at), $idLength, 'x')),
        range(1, 50),
    );
    $coverage = CoverageMap::of();
    $judged = [];

    for ($at = 1; $at <= $mutants; $at++) {
        $chosen = array_slice($tests, $at % 30, 20);
        $file = sprintf('src/F%d.php', $at);

        foreach ($chosen as $test) {
            $coverage = $coverage->covered(Path::of($file), Line::of(3), $test);
        }

        $judged[] = JudgedMutant::of(
            Verdicts::mutant(sprintf('%s:3', $file), Verdicts::LESS, MutatorFamily::Boundary, Verdicts::BOUNDARY),
            MutantJudgement::Survived,
        )->judgedBy(TestIds::of(...$chosen));
    }

    return JsonReport::encode(Verdicts::of(Floor::of(0), ...$judged)->withMatrix(KillMatrix::of(MatrixKind::Full, $coverage)));
}

it('writes each test\'s id once, so a mutant costs no more for its tests\' names than its hint names, and the report grows linearly in mutants', function (): void {
    $short = strlen(jsonReportOfSize(200, 20));
    $long = strlen(jsonReportOfSize(200, 220));

    // Each of fifty ids grows by 200 bytes in the table's id and name, and in each mutant's hint, which names three
    // tests at most; with ids in every mutant, each of its twenty would grow as well.
    expect($long - $short)->toBeLessThan((50 * 2 + 200 * 3) * 200 * 1.1)
        ->and(strlen(jsonReportOfSize(1600, 20)) / strlen(jsonReportOfSize(200, 20)))->toBeLessThan(8 * 1.05);
});

it('writes where the verdict comes from: the gate, the commit, the runner and each package it drives, the run\'s time and the baseline', function (): void {
    $provenance = Provenance::of(
        Version::of('nightworksio/mutation-gate', 'dev-main', 'abc123'),
        Path::of('floors.json'),
    )->judging(Revision::ref('562bc979'))->ranBy(Identity::of(
        'pest',
        Versions::of(
            Version::of('pestphp/pest', 'v4.1.0', 'def'),
            Version::of('phpunit/phpunit', '12.4.0', ''),
        ),
        Digest::of(str_repeat('a', 64)),
    ));
    $report = JsonReport::encode(Verdicts::passing()->withAccount(Verdicts::account()->withProvenance($provenance)));

    expect(Decoded::at($report, 'provenance'))->toBe([
        'gate' => ['package' => 'nightworksio/mutation-gate', 'version' => 'dev-main', 'reference' => 'abc123'],
        'commit' => '562bc979',
        'runner' => ['name' => 'pest', 'packages' => [
            ['package' => 'pestphp/pest', 'version' => 'v4.1.0', 'reference' => 'def'],
            ['package' => 'phpunit/phpunit', 'version' => '12.4.0', 'reference' => ''],
        ]],
        'wallSeconds' => 360.0,
        'baseline' => ['file' => 'floors.json', 'state' => 'stale'],
    ])->and(Schema::errors($report, Schema::at('resources/report.schema.json')))->toBe([])
        ->and(Decoded::at(JsonReport::encode(Verdicts::empty()), 'provenance'))->toBe(['baseline' => ['state' => 'current']]);
});

it('writes each owner group with its owners, score, judgement, counts and mutants, the unowned one with none', function (): void {
    $report = JsonReport::encode(Owners::verdict());
    $owners = Decoded::at($report, 'owners');

    expect(is_array($owners) ? count($owners) : $owners)->toBe(3)
        ->and(Decoded::at($report, 'owners', 0))->toBe([
            'owners' => ['@acme/payments', '@jo'],
            'score' => 33.33,
            'judgement' => 'passed',
            'said' => 'Code owned by @acme/payments @jo scores 33.33%.',
            'counts' => Decoded::at($report, 'owners', 0, 'counts'),
            'mutants' => Decoded::at($report, 'owners', 0, 'mutants'),
        ])
        ->and(Decoded::at($report, 'owners', 0, 'counts', 'survived'))->toBe(1)
        ->and(Decoded::at($report, 'owners', 0, 'counts', 'uncovered'))->toBe(1)
        ->and(Decoded::at($report, 'owners', 0, 'mutants'))->toHaveCount(3)
        ->and(Decoded::at($report, 'owners', 2, 'owners'))->toBe([])
        ->and(Decoded::at($report, 'owners', 2, 'said'))->toBe('Code with no owner scores 50.00%.')
        ->and(Decoded::at(JsonReport::encode(Verdicts::failing()), 'owners'))->toBe([]);
});

it('writes each owner with a floor apart from the groups, with its floor, score, judgement, counts and mutants', function (): void {
    $report = JsonReport::encode(Owners::floored());

    expect(Decoded::at($report, 'ownerFloors', 0))->toBe([
        'owner' => '@acme/payments',
        'floor' => 50.0,
        'score' => 33.33,
        'judgement' => 'failed',
        'said' => 'Code owned by @acme/payments scores 33.33%, below its floor of 50.00%.',
        'counts' => Decoded::at($report, 'ownerFloors', 0, 'counts'),
        'mutants' => Decoded::at($report, 'ownerFloors', 0, 'mutants'),
    ])
        ->and(Decoded::at($report, 'ownerFloors', 0, 'counts', 'survived'))->toBe(1)
        ->and(Decoded::at($report, 'ownerFloors', 1, 'judgement'))->toBe('passed')
        ->and(Decoded::at($report, 'owners', 0, 'judgement'))->toBe('passed')
        ->and(Decoded::at(JsonReport::encode(Owners::verdict()), 'ownerFloors'))->toBe([])
        ->and(Schema::errors($report, Schema::at('resources/report.schema.json')))->toBe([]);
});

it('writes each set of tests that fails without any mutant, by their places, with the mutants it leaves out', function (): void {
    $failing = Verdicts::failingUnmutated();
    $report = JsonReport::encode(Verdicts::of(Floor::of(50), $failing));
    $id = $failing->mutant()->id()->value();

    expect(Decoded::at($report, 'judgement'))->toBe('cannot-judge')
        ->and(Decoded::at($report, 'cannotJudge'))->toBe(['The tests fail without any mutant: MoneyTest::adds'])
        ->and(Decoded::at($report, 'failingUnmutated'))->toBe([['line' => 'The tests fail without any mutant: MoneyTest::adds', 'tests' => [0], 'mutants' => [$id]]])
        ->and(Decoded::at($report, 'tests', 0, 'id'))->toBe('MoneyTest::adds')
        ->and(Decoded::at($report, 'mutants', 0))->toMatchArray(['status' => 'fails-unmutated', 'judgement' => 'fails-unmutated', 'killedBy' => [], 'failingUnmutated' => [0]]);
});

/** A survivor rules find something to try for, on a changed line, beside a kill they find nothing for. */
function attemptedVerdict(): Verdict
{
    $reach = Reach::nothing(Packages::of(Trees::none()))->withLines(Path::of('src/A.php'), Lines::of(Line::of(1)));
    $mutant = static fn(string $at): Mutant => Verdicts::mutant($at, 'Plus', MutatorFamily::Arithmetic, Verdicts::diff('$a + 1', '$a - 1'));

    return Verdicts::of(
        Floor::of(80),
        JudgedMutant::of($mutant('src/A.php:1'), MutantJudgement::Survived)->within($reach),
        JudgedMutant::of($mutant('src/A.php:2'), MutantJudgement::Killed),
    );
}

it('writes what to try with a survivor in the JSON report, and nothing with a kill', function (): void {
    $mutants = JsonReport::of(attemptedVerdict())['mutants'];

    expect($mutants[0]['try'] ?? null)->toBe('use `$a` at 3.')
        ->and($mutants[1])->not->toHaveKey('try');
});

it('writes the minutes the CI bills, priced where the team gives a rate, as the schema holds them', function (): void {
    $billed = Cost::of(
        RunTime::estimated(Seconds::of(420.0), Seconds::of(900.0), 16),
        RunTime::measured(Seconds::of(360.0), Seconds::of(840.0), 15),
        Seconds::of(0.0),
        Seconds::of(60.0),
    )->pricedAt(Rate::perMinute(0.5, 'EUR'));
    $report = JsonReport::encode(Verdicts::failing()->withAccount(Verdicts::account()->withCost($billed)));
    $euros = static fn(float $amount): array => ['amount' => $amount, 'currency' => 'EUR'];

    expect(Schema::errors($report, Schema::at('resources/report.schema.json')))->toBe([])
        ->and(Decoded::at($report, 'cost', 'planned'))
        ->toBe(['wallSeconds' => 420.0, 'runnerSeconds' => 900.0, 'billedMinutes' => 16, 'price' => $euros(7.5), 'billedPrice' => $euros(8.0)])
        ->and(Decoded::at($report, 'cost', 'measured'))
        ->toBe(['wallSeconds' => 360.0, 'runnerSeconds' => 840.0, 'billedMinutes' => 15, 'price' => $euros(7.0), 'billedPrice' => $euros(7.5)]);
});

it('names the pass whose verdict a run reused, its inputs identical, and names none for a verdict that stands for another reason', function (): void {
    $at = Instant::at(new DateTimeImmutable('2026-11-19T12:00:00Z'));
    $inputs = Digest::sha256Of('every input');
    $passed = Passed::of(Revision::ref(str_repeat('a', 40)), 'mutation / verdict', 0)
        ->passedAt($at)
        ->judgedIn(JudgingRun::of($inputs, '', whole: false));
    $reported = static fn(Passed $passed): string => JsonReport::encode(Verdict::of(TreeVerdicts::standingOn(
        Unchanged::standing(StandsBecause::IdenticalInputs, $passed, $at, 'pull request #7'),
    )));
    $judged = $reported($passed->judgedIn(JudgingRun::of($inputs, 'https://github.com/octo/gate/actions/runs/9', whole: true)));
    $stood = JsonReport::encode(Verdict::of(TreeVerdicts::standingOn(Unchanged::since($passed, $at))));

    expect(Decoded::at($judged, 'reused'))->toBe([
        'commit' => str_repeat('a', 40),
        'from' => 'pull request #7',
        'inputs' => $inputs->value(),
        'run' => 'https://github.com/octo/gate/actions/runs/9',
    ])
        ->and(Decoded::at($reported($passed), 'reused'))->toBe(['commit' => str_repeat('a', 40), 'from' => 'pull request #7', 'inputs' => $inputs->value()])
        ->and(Decoded::keys($stood))->not->toContain('reused')
        ->and(Schema::errors($judged, Schema::at('resources/report.schema.json')))->toBe([])
        ->and(Schema::errors($reported($passed), Schema::at('resources/report.schema.json')))->toBe([]);
});
