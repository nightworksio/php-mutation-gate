<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Filesystem\Directory;
use NightWorksIO\MutationGate\Adapter\Project\TestSuite;
use NightWorksIO\MutationGate\Cli\ExitCode;
use NightWorksIO\MutationGate\Cli\Flow\Handoff;
use NightWorksIO\MutationGate\Cli\Flow\Judged;
use NightWorksIO\MutationGate\Cli\Flow\Judging;
use NightWorksIO\MutationGate\Cli\Flow\Results;
use NightWorksIO\MutationGate\Cli\Flow\Running;
use NightWorksIO\MutationGate\Cli\Flow\Workspace;
use NightWorksIO\MutationGate\Config\Baseline as BaselineSetting;
use NightWorksIO\MutationGate\Config\Ci;
use NightWorksIO\MutationGate\Config\Floor as NewCodeFloor;
use NightWorksIO\MutationGate\Config\NewCode;
use NightWorksIO\MutationGate\Config\Owner;
use NightWorksIO\MutationGate\Config\Proofs;
use NightWorksIO\MutationGate\Config\Report;
use NightWorksIO\MutationGate\Core\Baseline\Baseline;
use NightWorksIO\MutationGate\Core\Baseline\BaselineFile;
use NightWorksIO\MutationGate\Core\Baseline\Entry;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Change\CannotTell;
use NightWorksIO\MutationGate\Core\Change\Change;
use NightWorksIO\MutationGate\Core\Change\Changes;
use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\Ci\RunOn;
use NightWorksIO\MutationGate\Core\Config\Settings;
use NightWorksIO\MutationGate\Core\Cost\RunTimings;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMapFile;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Lines;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\GateCommand;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\NotWritten;
use NightWorksIO\MutationGate\Core\Plan\Considered;
use NightWorksIO\MutationGate\Core\Plan\ShardId;
use NightWorksIO\MutationGate\Core\Proof\Digests;
use NightWorksIO\MutationGate\Core\Proof\GateRelease;
use NightWorksIO\MutationGate\Core\Proof\Inputs;
use NightWorksIO\MutationGate\Core\Proof\JudgingRun;
use NightWorksIO\MutationGate\Core\Proof\Ledger;
use NightWorksIO\MutationGate\Core\Proof\Passed;
use NightWorksIO\MutationGate\Core\Proof\Proof;
use NightWorksIO\MutationGate\Core\Proof\Run;
use NightWorksIO\MutationGate\Core\Proof\Scope;
use NightWorksIO\MutationGate\Core\Proof\Unreadable;
use NightWorksIO\MutationGate\Core\Proof\UnreadReason;
use NightWorksIO\MutationGate\Core\Pruning\MutatorNames;
use NightWorksIO\MutationGate\Core\Pruning\Pruned;
use NightWorksIO\MutationGate\Core\Reach\Reason;
use NightWorksIO\MutationGate\Core\Reach\Reasons;
use NightWorksIO\MutationGate\Core\Report\JsonReport;
use NightWorksIO\MutationGate\Core\Score\Floor;
use NightWorksIO\MutationGate\Core\Score\Undeclared;
use NightWorksIO\MutationGate\Core\Test\SuiteDirectory;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestName;
use NightWorksIO\MutationGate\Core\Test\TestNames;
use NightWorksIO\MutationGate\Core\Time\Instant;
use NightWorksIO\MutationGate\Core\Unit\Units;
use NightWorksIO\MutationGate\Core\Verdict\JudgedKill;
use NightWorksIO\MutationGate\Core\Verdict\JudgedMutant;
use NightWorksIO\MutationGate\Core\Verdict\Judgement;
use NightWorksIO\MutationGate\Core\Verdict\NewCodeVerdict;
use NightWorksIO\MutationGate\Core\Verdict\OwnerVerdict;
use NightWorksIO\MutationGate\Core\Verdict\Verdict;
use NightWorksIO\MutationGate\Core\Verdict\Warning;
use NightWorksIO\MutationGate\Core\Verdict\Warnings;
use NightWorksIO\MutationGate\Port\Reporter;
use NightWorksIO\MutationGate\Tests\Fakes\ChangeSourceFake;
use NightWorksIO\MutationGate\Tests\Fakes\ProofStoreFake;
use NightWorksIO\MutationGate\Tests\Fakes\ReporterFake;
use NightWorksIO\MutationGate\Tests\Fakes\TreeSourceFake;
use NightWorksIO\MutationGate\Tests\Support\Configs;
use NightWorksIO\MutationGate\Tests\Support\Decoded;
use NightWorksIO\MutationGate\Tests\Support\Flows;
use NightWorksIO\MutationGate\Tests\Support\HandedMaps;
use NightWorksIO\MutationGate\Tests\Support\JudgingRuns;
use NightWorksIO\MutationGate\Tests\Support\LedgerRead;
use NightWorksIO\MutationGate\Tests\Support\Moment;
use NightWorksIO\MutationGate\Tests\Support\Planned;
use NightWorksIO\MutationGate\Tests\Support\Scratch;

afterEach(function (): void {
    Scratch::sweep();
});

$makeTree = static fn(): Closure => JudgingRuns::tree(...);
$makeReporting = static fn(): Closure => JudgingRuns::reporting(...);
$makeJudged = static fn(): Closure => JudgingRuns::judged(...);

it('judges every tree whole, records the run, and reports it, timed by each shard\'s result', function () use ($makeTree, $makeReporting, $makeJudged): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $project = Flows::project();
    $store = new ProofStoreFake();
    $recorded = new ReporterFake();

    $judgement = $judged(
        Planned::twoShards(),
        Flows::adapters($project, [], $store, $tree(Floor::of(50))),
        JudgingRuns::settings(),
        $reporting($recorded),
    );
    $verdict = JudgingRuns::verdictOf($judgement);

    expect($judgement instanceof Judged ? $judgement->said : $judgement)
        ->toBe(['Wrote memory:refs/heads/main.', 'Wrote memory.'])
        ->and($recorded->reported)->toBe([$verdict])
        ->and($verdict->judgement())->toBe(Judgement::Failed)
        ->and(count($verdict->trees()->units()))->toBe(2)
        ->and(count($verdict->trees()->mutants()))->toBe(5)
        ->and(count($verdict->sets()->newCode()))->toBe(0)
        ->and(count($verdict->failures()))->toBe(0)
        ->and($judgement instanceof Judged ? $judgement->exitCode() : $judgement)->toBe(ExitCode::Failed)
        ->and(LedgerRead::ledger($store->read(Scope::branch('main')))->runs()->passed())->toBeInstanceOf(CannotTell::class)
        ->and($verdict->account()->timings() instanceof RunTimings ? count([...$verdict->account()->timings()->shards()]) : 0)
        ->toBe(2);
});

it('says where the verdict comes from: this gate, the commit the plan judged, the runner and the baseline file', function () use ($makeTree, $makeReporting, $makeJudged): void {
    $verdict = JudgingRuns::verdictOf($makeJudged()(
        Planned::twoShards(),
        Flows::adapters(Flows::project(), [], new ProofStoreFake(), $makeTree()(Floor::of(50))),
        JudgingRuns::settings(),
        $makeReporting()(new ReporterFake()),
    ));
    $provenance = Decoded::at(JsonReport::encode($verdict), 'provenance');

    expect(is_array($provenance) ? array_keys($provenance) : $provenance)->toBe(['gate', 'commit', 'runner', 'wallSeconds', 'baseline'])
        ->and(Decoded::at(JsonReport::encode($verdict), 'provenance', 'gate'))->toBe(['package' => 'nightworksio/mutation-gate', 'version' => '1.0.0', 'reference' => 'gate'])
        ->and(Decoded::at(JsonReport::encode($verdict), 'provenance', 'commit'))->toBe(Planned::twoShards()->commit()->name())
        ->and(Decoded::at(JsonReport::encode($verdict), 'provenance', 'baseline', 'file'))->toBe('mutation-gate.baseline.json');
});

it('judges a plan\'s results again as the verdict did, reporting nothing and writing no ledger', function () use ($makeTree, $makeReporting, $makeJudged): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $project = Flows::project();
    $store = new ProofStoreFake();
    $adapters = Flows::adapters($project, [], $store, $tree(Floor::of(50)));
    $plan = Planned::twoShards();
    $first = JudgingRuns::verdictOf($judged($plan, $adapters, JudgingRuns::settings(), $reporting(new ReporterFake())));
    $written = $store->read(Scope::branch('main'));
    $recorded = new ReporterFake();
    $results = Results::read($plan, Workspace::results(), $adapters->project);

    $again = $results instanceof Results
        ? new Judging($adapters, JudgingRuns::settings(), Flows::setup(), $reporting($recorded))->again($plan, $results)
        : $results;

    expect($again instanceof Verdict ? [$again->judgement(), count($again->trees()->mutants())] : $again)
        ->toBe([$first->judgement(), count($first->trees()->mutants())])
        ->and($recorded->reported)->toBe([])
        ->and($store->read(Scope::branch('main')))->toEqual($written);
});

it('cannot judge again where the trees or the baseline cannot be read', function (string $broken) use ($makeTree, $makeReporting): void {
    $tree = $makeTree();
    $reporting = $makeReporting();

    $project = Flows::project();
    $trees = $broken === 'trees' ? new TreeSourceFake(CannotJudge::because('No trees.')) : $tree(Floor::of(50));

    if ($broken === 'baseline') {
        Scratch::write($project, 'mutation-gate.baseline.json', '{');
    }

    $adapters = Flows::adapters($project, [], new ProofStoreFake(), $trees);
    $again = new Judging($adapters, JudgingRuns::settings(), Flows::setup(), $reporting(new ReporterFake()))
        ->again(Planned::twoShards(), JudgingRuns::noResults($project));

    $baseline = BaselineFile::decode('{', Path::of('mutation-gate.baseline.json'), GateCommand::installed());
    $unreadable = $baseline instanceof CannotJudge ? $baseline->why() : 'a baseline';

    expect($again instanceof CannotJudge ? $again->why() : $again)->toBe($broken === 'trees' ? 'No trees.' : $unreadable);
})->with(['trees', 'baseline']);

it('records a pass under the check the config names', function () use ($makeTree, $makeReporting, $makeJudged): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $project = Flows::project();
    $store = new ProofStoreFake();

    $verdict = JudgingRuns::verdictOf($judged(
        Planned::twoShards(),
        Flows::adapters($project, [], $store, $tree(Floor::of(40))),
        JudgingRuns::settings(Ci::check('gate / verdict')),
        $reporting(new ReporterFake()),
    ));

    expect($verdict->judgement())->toBe(Judgement::Passed)
        ->and(LedgerRead::ledger($store->read(Scope::branch('main')))->runs()->passed())
        ->toEqual(Passed::of(Revision::ref(Flows::HEAD), 'gate / verdict', 0)->passedAt(Instant::at(new DateTimeImmutable(Configs::NOW)))->judgedBy(GateRelease::of(Flows::setup()->gate))->judgedIn(JudgingRun::of(NotGiven::value(), '', whole: true)));
});

it('records a pass measured against its own scope\'s coverage map as one that used its own scope, which the default branch never trusts', function () use ($makeTree, $makeReporting, $makeJudged): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $project = Flows::project();
    $store = new ProofStoreFake();
    $plan = Planned::twoShards();

    JudgingRuns::verdictOf($judged(
        $plan->briefed($plan->briefing()->reading($plan->briefing()->inputs()->onOwnScopeCoverage())),
        Flows::adapters($project, [], $store, $tree(Floor::of(40))),
        JudgingRuns::settings(),
        $reporting(new ReporterFake()),
    ));
    $passed = LedgerRead::ledger($store->read(Scope::branch('main')))->runs()->passed();

    expect($passed)->toEqual(Passed::of(Revision::ref(Flows::HEAD), 'mutation / verdict', 0)->passedAt(Instant::at(new DateTimeImmutable(Configs::NOW)))->judgedBy(GateRelease::of(Flows::setup()->gate))->judgedIn(JudgingRun::of(NotGiven::value(), '', whole: true))->onOwnScopeCoverage())
        ->and($passed instanceof Passed && $passed->usedOwnScope())->toBeTrue();
});

it('says what a reporter could not write', function () use ($makeTree, $makeReporting, $makeJudged): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $unwritten = new class implements Reporter {
        public function report(Verdict $verdict): NotWritten
        {
            return NotWritten::because('The disk is full.');
        }
    };

    $judgement = $judged(
        Planned::twoShards(),
        Flows::adapters(Flows::project(), [], $tree(Floor::of(50))),
        JudgingRuns::settings(),
        $reporting($unwritten),
    );

    expect($judgement instanceof Judged ? $judgement->said : $judgement)
        ->toBe(['Wrote memory:refs/heads/main.', 'The disk is full.']);
});

it('says why the ledger was not written', function () use ($makeTree, $makeReporting, $makeJudged): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $judgement = $judged(
        Planned::twoShards(),
        Flows::adapters(Flows::project(), [], $tree(Floor::of(50))),
        JudgingRuns::settings(Proofs::readOnly()),
        $reporting(new ReporterFake()),
    );

    expect($judgement instanceof Judged ? $judgement->said[0] : $judgement)
        ->toBe('proofs.write is never, so the ledger of refs/heads/main is read and not written.');
});

it('cannot judge where the ledger cannot learn what a shard cost, and reports nothing', function () use (
    $makeTree,
    $makeReporting,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();

    $project = Flows::project();
    $recorded = new ReporterFake();
    $adapters = Flows::adapters($project, [], $tree(Floor::of(50)));
    $plan = Planned::handedIn($project, Planned::twoShards());
    new Running($adapters, JudgingRuns::settings(), Flows::setup())->runAll($plan, Workspace::results());
    unlink(sprintf('%s/%s', $project, CoverageMapFile::in(Workspace::shardCoverage(ShardId::of(1)))->value()));
    $results = Results::read($plan, Workspace::results(), $adapters->project);

    $judgement = $results instanceof Results
        ? new Judging($adapters, JudgingRuns::settings(), Flows::setup(), $reporting($recorded))->verdict($plan, $results)
        : $results;

    expect($judgement)->toEqual(new Handoff(Directory::at($project), HandedMaps::limits())->read(ShardId::of(1)))
        ->and($judgement)->toBeInstanceOf(CannotJudge::class)
        ->and($recorded->reported)->toBe([]);
});

it('stops a CI run on a tree held to no floor once it reported and recorded what it measured', function () use (
    $makeTree,
    $makeReporting,
    $makeJudged,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $store = new ProofStoreFake();
    $judgement = $judged(
        Planned::twoShards(),
        Flows::adapters(Flows::project(), ['CI' => 'true'], $tree(Undeclared::floor()), $store),
        JudgingRuns::settings(),
        $reporting(new ReporterFake()),
    );
    $verdict = JudgingRuns::verdictOf($judgement);

    expect($judgement instanceof Judged ? $judgement->exitCode() : $judgement)->toBe(ExitCode::CannotJudge)
        ->and(JudgingRuns::texts($verdict->failures()))->toBe([
            sprintf(
                "%s\n%s %s",
                'src has no floor: no floor is declared for it, and the baseline holds none.',
                'A tree is never held to no floor.',
                'Run vendor/bin/mutation-gate baseline --write and commit mutation-gate.baseline.json.',
            ),
            sprintf(
                "The baseline this run measured, ready to commit as mutation-gate.baseline.json:\n%s",
                BaselineFile::encode(Baseline::of(Entry::of(Path::of('src'), Floor::of(40)))),
            ),
        ])
        ->and($verdict->warnings())->toHaveCount(0)
        ->and($judgement instanceof Judged ? $judgement->said : $judgement)->toHaveCount(2)
        ->and(LedgerRead::ledger($store->read(Scope::branch('main')))->proofs())->toHaveCount(2);
});

it('warns of a tree held to no floor outside CI', function () use ($makeTree, $makeReporting, $makeJudged): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $verdict = JudgingRuns::verdictOf($judged(
        Planned::twoShards(),
        Flows::adapters(Flows::project(), [], $tree(Undeclared::floor())),
        JudgingRuns::settings(BaselineSetting::at('floors.json')),
        $reporting(new ReporterFake()),
    ));

    expect(JudgingRuns::texts($verdict->warnings()))
        ->toBe(['src has no floor yet. Run vendor/bin/mutation-gate baseline --write and commit floors.json.']);
});

it('groups every mutant by the owners the CODEOWNERS at the plan\'s commit names, and warns of each line it skips', function () use ($makeTree, $makeReporting, $makeJudged): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();
    $checkout = new ChangeSourceFake(Revision::ref('base'), Changes::none(), [
        Flows::HEAD => [...Flows::FILES, '.github/CODEOWNERS' => "/src/Money.php @acme/money\n!src/Held.php @jo\n"],
    ]);

    $verdict = JudgingRuns::verdictOf($judged(
        Planned::twoShards(),
        Flows::adapters(Flows::project(), [], $tree(Floor::of(50)), $checkout),
        JudgingRuns::settings(),
        $reporting(new ReporterFake()),
    ));
    $owned = 0;

    foreach ($verdict->sets()->owners() as $group) {
        $owned += count($group->mutants());
    }

    expect(array_map(static fn(OwnerVerdict $group): string => $group->group()->name(), [...$verdict->sets()->owners()]))
        ->toBe(['@acme/money', 'unowned'])
        ->and($owned)->toBe(count($verdict->trees()->mutants()))
        ->and(JudgingRuns::texts($verdict->warnings()))
        ->toBe(['.github/CODEOWNERS line 2 is skipped: a pattern that starts with `!` negates, which CODEOWNERS does not.']);
});

it('holds each owner `owners.floors` names to its floor, over the files the CODEOWNERS at the plan\'s commit gives it, and warns of a key that is no owner', function () use ($makeTree, $makeReporting, $makeJudged): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();
    $checkout = new ChangeSourceFake(Revision::ref('base'), Changes::none(), [
        Flows::HEAD => [...Flows::FILES, '.github/CODEOWNERS' => "/src/Money.php @acme/money\n"],
    ]);

    $verdict = JudgingRuns::verdictOf($judged(
        Planned::twoShards(),
        Flows::adapters(Flows::project(), [], $tree(Floor::of(0)), $checkout),
        JudgingRuns::settings(Owner::floor('@acme/money', 100), Owner::floor('@nobody', 50), Owner::floor('money', 50)),
        $reporting(new ReporterFake()),
    ));
    [$money, $nobody] = [...$verdict->sets()->ownerFloors()];

    expect([$money->owner()->value(), $money->floor(), $nobody->judgement()])
        ->toEqual(['@acme/money', Floor::of(100), Judgement::NothingToMutate])
        ->and(count($money->mutants()))->toBeGreaterThan(0)
        ->and($money->judgement())->toBe(Judgement::Failed)
        ->and($verdict->sets()->ownerFloors())->toHaveCount(2)
        ->and(JudgingRuns::texts($verdict->warnings()))
        ->toContain('owners.floors names money, which no CODEOWNERS rule can name as an owner, so it holds no code to its floor.')
        ->and($verdict->judgement())->toBe(Judgement::Failed);
});

it('has the comment mention owners the first time unless owners.mention says never', function (Settings $settings, bool $first) use ($makeTree, $makeReporting, $makeJudged): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();
    $checkout = new ChangeSourceFake(Revision::ref('base'), Changes::none(), [
        Flows::HEAD => [...Flows::FILES, '.github/CODEOWNERS' => "/src/Money.php @acme/money\n"],
    ]);

    $verdict = JudgingRuns::verdictOf($judged(
        Planned::twoShards(),
        Flows::adapters(Flows::project(), [], $tree(Floor::of(0)), $checkout),
        $settings,
        $reporting(new ReporterFake()),
    ));

    expect($verdict->sets()->owners()->mentionsFirst())->toBe($first);
})->with([
    'by default' => [fn(): Settings => JudgingRuns::settings(), true],
    'never' => [fn(): Settings => JudgingRuns::settings(Owner::neverMentioned()), false],
    'first' => [fn(): Settings => JudgingRuns::settings(Owner::mentionedFirst()), true],
]);

it('warns of each mutator set a preset turns on that is not installed', function () use ($makeReporting, $makeJudged): void {
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $skipped = Warning::that('The laravel preset turns on the mutator set "laravel", which is not installed: `composer require --dev nightworksio/mutation-gate-laravel`');
    $verdict = JudgingRuns::verdictOf($judged(
        Planned::twoShards(),
        Flows::adapters(Flows::project(), [], Warnings::of($skipped)),
        JudgingRuns::settings(),
        $reporting(new ReporterFake()),
    ));

    expect(JudgingRuns::texts($verdict->warnings()))->toContain($skipped->text());
});

it('warns of the suites whose tests the gate runs none of, as they serve the application from another process', function () use ($makeReporting, $makeJudged): void {
    $reporting = $makeReporting();
    $judged = $makeJudged();
    $suite = TestSuite::conventional(SuiteDirectory::conventional())->leaving(['Acceptance', 'Api']);

    $verdict = JudgingRuns::verdictOf($judged(
        Planned::twoShards(),
        Flows::adapters(Flows::project(), [], $suite),
        JudgingRuns::settings(),
        $reporting(new ReporterFake()),
    ));

    expect(JudgingRuns::texts($verdict->warnings()))->toContain(
        "The suites Acceptance, Api serve the application from another process, where a mutant cannot be served,\n"
        . 'so the gate runs none of their tests: a line only they run reads as uncovered.',
    );
});

it('says in the verdict why a ledger could not be read, before what else it warns of', function () use (
    $makeTree,
    $makeReporting,
    $makeJudged,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $unread = Unreadable::because(UnreadReason::Refused, 'https://ledgers.example.com', 'HTTP 503');
    $verdict = JudgingRuns::verdictOf($judged(
        Planned::twoShards(),
        Flows::adapters(Flows::project(), [], $tree(Undeclared::floor()), ProofStoreFake::unreadable($unread)),
        JudgingRuns::settings(BaselineSetting::at('floors.json')),
        $reporting(new ReporterFake()),
    ));

    expect(JudgingRuns::texts($verdict->warnings()))->toBe([
        'The ledger is unreadable from https://ledgers.example.com: HTTP 503. The run judges without it.',
        'src has no floor yet. Run vendor/bin/mutation-gate baseline --write and commit floors.json.',
    ]);
});

it('holds each tree to the higher of its declared floor and the baseline\'s', function () use (
    $makeTree,
    $makeReporting,
    $makeJudged,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $project = Flows::project();
    Scratch::write($project, 'mutation-gate.baseline.json', BaselineFile::encode(
        Baseline::of(Entry::of(Path::of('src'), Floor::of(45))),
    ));

    $verdict = JudgingRuns::verdictOf($judged(
        Planned::twoShards(),
        Flows::adapters($project, [], $tree(Floor::of(40))),
        JudgingRuns::settings(),
        $reporting(new ReporterFake()),
    ));

    expect($verdict->judgement())->toBe(Judgement::Failed);
});

it('cannot judge a baseline it cannot read', function () use ($makeTree, $makeReporting): void {
    $tree = $makeTree();
    $reporting = $makeReporting();

    $project = Flows::project();
    Scratch::write($project, 'mutation-gate.baseline.json', 'not a baseline');

    $judgement = new Judging(
        Flows::adapters($project, [], $tree(Floor::of(40))),
        JudgingRuns::settings(),
        Flows::setup(),
        $reporting(new ReporterFake()),
    )->verdict(Planned::of(), JudgingRuns::noResults($project));

    expect($judgement)->toEqual(BaselineFile::decode('not a baseline', Path::of('mutation-gate.baseline.json'), GateCommand::installed()))
        ->and($judgement)->toBeInstanceOf(CannotJudge::class);
});

it('cannot judge where the trees cannot be read', function () use ($makeReporting): void {
    $reporting = $makeReporting();

    $project = Flows::project();
    $unread = new TreeSourceFake(CannotJudge::because('There is no composer.json.'));

    $judgement = new Judging(
        Flows::adapters($project, [], $unread),
        JudgingRuns::settings(),
        Flows::setup(),
        $reporting(new ReporterFake()),
    )->verdict(Planned::of(), JudgingRuns::noResults($project));

    expect($judgement)->toEqual(CannotJudge::because('There is no composer.json.'));
});

it('cannot judge with a report it cannot build', function () use ($makeTree, $makeReporting): void {
    $tree = $makeTree();
    $reporting = $makeReporting();

    $project = Flows::project();

    $judgement = new Judging(
        Flows::adapters($project, [], $tree(Floor::of(40))),
        Flows::settings(Report::uses('nowhere')),
        Flows::setup(),
        $reporting(new ReporterFake()),
    )->verdict(Planned::of(), JudgingRuns::noResults($project));

    expect($judgement instanceof CannotJudge ? $judgement->why() : $judgement)->toContain('nowhere');
});

it('judges a pull request\'s new code against its own floor, and fails a raise not committed with it', function () use (
    $makeTree,
    $makeReporting,
    $makeJudged,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $plan = Planned::twoShards()
        ->on(RunOn::at(Scope::pullRequest(7), Scope::branch('main')))
        ->considering(Considered::everything()->reaching(
            Changes::of(Change::modified(Path::of('src/Money.php'), Lines::of(Line::of(16)))),
            Reasons::of(Reason::that('src/Money.php changed.')),
        ));

    $verdict = JudgingRuns::verdictOf($judged(
        $plan,
        Flows::adapters(Flows::project(), [], $tree(Floor::of(30))),
        JudgingRuns::settings(NewCodeFloor::of(80)),
        $reporting(new ReporterFake()),
    ));
    $newCode = [...$verdict->sets()->newCode()];

    expect(count($newCode))->toBe(1)
        ->and($newCode[0]->floor())->toEqual(Floor::of(80))
        ->and(count($newCode[0]->mutants()))->toBe(1)
        ->and(JudgingRuns::texts($verdict->reach()))->toBe(['src/Money.php changed.'])
        ->and(JudgingRuns::texts($verdict->failures()))->toBe([<<<'SAID'
            src scored 40, above the floor of 30 it was held to. Commit the raised floor with this change:
            run vendor/bin/mutation-gate baseline --write and commit mutation-gate.baseline.json.
            SAID])
        ->and($verdict->judgement())->toBe(Judgement::Failed);
});

it('holds a pull request or merge group to its new code alone where newCode.alone says so, showing a tree below its floor without failing on it', function (Closure $on, bool $alone, array $sets, Judgement $judgement) use (
    $makeTree,
    $makeReporting,
    $makeJudged,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $runOn = $on();
    assert($runOn instanceof RunOn);
    $plan = Planned::twoShards()
        ->on($runOn)
        ->considering(Considered::everything()->reaching(
            Changes::of(Change::modified(Path::of('src/Money.php'), Lines::of(Line::of(16)))),
            Reasons::of(Reason::that('src/Money.php changed.')),
        ));

    $verdict = JudgingRuns::verdictOf($judged(
        $plan,
        Flows::adapters(Flows::project(), [], $tree(Floor::of(90))),
        JudgingRuns::settings(NewCodeFloor::of(0), $alone ? NewCode::heldAlone() : NewCode::heldWithTheTrees()),
        $reporting(new ReporterFake()),
    ));
    $trees = [...$verdict->trees()];
    $newCode = [...$verdict->sets()->newCode()];

    expect($trees[0]->judgement())->toBe(Judgement::Failed)
        ->and(array_map(static fn(NewCodeVerdict $set): Judgement => $set->judgement(), $newCode))
        ->toBe($sets)
        ->and(JudgingRuns::texts($verdict->failures()))->toBe([])
        ->and($verdict->judgement())->toBe($judgement);
})->with([
    'a pull request held to its trees too' => [fn(): RunOn => RunOn::at(Scope::pullRequest(7), Scope::branch('main')), false, [Judgement::Passed], Judgement::Failed],
    'a pull request held to its new code alone' => [fn(): RunOn => RunOn::at(Scope::pullRequest(7), Scope::branch('main')), true, [Judgement::Passed], Judgement::Passed],
    'a merge group held to its new code alone' => [fn(): RunOn => RunOn::mergeGroup(Revision::ref('base'), Scope::branch('main')), true, [Judgement::Passed], Judgement::Passed],
    'the default branch, held to its trees whatever the setting' => [fn(): RunOn => RunOn::at(Scope::branch('main'), Scope::branch('main')), true, [], Judgement::Failed],
]);

it('judges a merge group\'s new code against its own floor, and reports a raise nothing can commit to it', function () use (
    $makeTree,
    $makeReporting,
    $makeJudged,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $plan = Planned::twoShards()
        ->on(RunOn::mergeGroup(Revision::ref('base'), Scope::branch('main')))
        ->considering(Considered::everything()->reaching(
            Changes::of(Change::modified(Path::of('src/Money.php'), Lines::of(Line::of(16)))),
            Reasons::of(Reason::that('src/Money.php changed.')),
        ));

    $verdict = JudgingRuns::verdictOf($judged(
        $plan,
        Flows::adapters(Flows::project(), [], $tree(Floor::of(30))),
        JudgingRuns::settings(NewCodeFloor::of(80)),
        $reporting(new ReporterFake()),
    ));
    $newCode = [...$verdict->sets()->newCode()];

    expect(count($newCode))->toBe(1)
        ->and($newCode[0]->floor())->toEqual(Floor::of(80))
        ->and(JudgingRuns::texts($verdict->failures()))->toBe([]);
});

it('only reports a raise in a pull request where baseline.improvement is report', function () use (
    $makeTree,
    $makeReporting,
    $makeJudged,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $plan = Planned::twoShards()->on(RunOn::at(Scope::pullRequest(7), Scope::branch('main')));

    $verdict = JudgingRuns::verdictOf($judged(
        $plan,
        Flows::adapters(Flows::project(), [], $tree(Floor::of(30))),
        JudgingRuns::settings(BaselineSetting::reportingImprovement(), NewCodeFloor::of(0)),
        $reporting(new ReporterFake()),
    ));

    expect(count($verdict->failures()))->toBe(0)
        ->and($verdict->judgement())->toBe(Judgement::Passed);
});

it('fails a pull request or a merge group that lowers a floor the default branch holds without a reason', function (RunOn $runOn) use (
    $makeTree,
    $makeReporting,
    $makeJudged,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $project = Flows::project();
    Scratch::write($project, 'mutation-gate.baseline.json', BaselineFile::encode(
        Baseline::of(Entry::of(Path::of('src'), Floor::of(40))),
    ));
    $onMain = BaselineFile::encode(Baseline::of(Entry::of(Path::of('src'), Floor::of(45))));
    $changes = new ChangeSourceFake(Revision::ref('base'), Changes::none(), [
        Revision::workingTree()->name() => Flows::FILES,
        'refs/remotes/origin/main' => ['mutation-gate.baseline.json' => $onMain],
    ]);
    $plan = Planned::twoShards()->on($runOn);

    $verdict = JudgingRuns::verdictOf($judged(
        $plan,
        Flows::adapters($project, [], $tree(Floor::of(30)), $changes),
        JudgingRuns::settings(NewCodeFloor::of(0)),
        $reporting(new ReporterFake()),
    ));

    expect(JudgingRuns::texts($verdict->failures()))->toBe([<<<'SAID'
        The floor of src went down from 45 to 40 with no reason. A floor goes down only on purpose:
        add "lowered": { "from": 45, "reason": "…" } to its entry in the baseline.
        SAID]);
})->with([
    'a pull request' => [fn(): RunOn => RunOn::at(Scope::pullRequest(7), Scope::branch('main'))],
    'a merge group' => [fn(): RunOn => RunOn::mergeGroup(Revision::ref('base'), Scope::branch('main'))],
]);

it('cannot judge a pull request where git cannot read the default branch\'s baseline', function () use (
    $makeTree,
    $makeReporting,
    $makeJudged,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $shallow = new ChangeSourceFake(Revision::ref('base'), Changes::none(), [
        Revision::workingTree()->name() => Flows::FILES,
    ]);
    $plan = Planned::twoShards()->on(RunOn::at(Scope::pullRequest(7), Scope::branch('main')));
    $store = new ProofStoreFake();

    $judgement = $judged(
        $plan,
        Flows::adapters(Flows::project(), [], $tree(Floor::of(30)), $shallow, $store),
        JudgingRuns::settings(NewCodeFloor::of(0)),
        $reporting(new ReporterFake()),
    );

    expect($judgement)->toEqual(CannotJudge::because(sprintf(
        "%s\n%s %s\n%s",
        'The baseline refs/remotes/origin/main holds cannot be read,',
        'so a floor lowered here cannot be checked against it.',
        'refs/remotes/origin/main is not a revision this repository has.',
        'Fetch the default branch into the checkout before the verdict.',
    )))
        ->and(LedgerRead::ledger($store->read(Scope::pullRequest(7))))->toEqual(Ledger::empty());
});

it('counts the proofs and the results of its own scope it took, and records how many it used', function () use (
    $makeTree,
    $makeReporting,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();

    $project = Flows::project();
    $store = new ProofStoreFake();
    $plan = Planned::of()
        ->on(RunOn::at(Scope::pullRequest(7), Scope::branch('main')))
        ->considering(
            Considered::everything()->proving(Units::of(Planned::money()))->carrying(Units::of(Planned::held())),
        )
        ->digesting(Digests::of(Digest::sha256Of('mutation'))->withSource(Path::of('src/Held.php'), Digest::sha256Of('src/Held.php')));
    $run = Run::of('github:1/1', Moment::at('2026-09-29T12:00:00Z'), $plan->base());
    $proofOf = static fn(string $key, string $file): Proof => Proof::of(
        Digest::sha256Of($key),
        Path::of($file),
        Flows::mutantsOf($file),
        $run,
    )->withInputs(Inputs::of(Digest::sha256Of($file), Digest::sha256Of('mutation')));
    $store->write(
        Scope::pullRequest(7),
        Ledger::empty()
            ->withProof($proofOf('money', 'src/Money.php'))
            ->withProof($proofOf('elsewhere', 'src/Held.php')),
    );

    $judgement = new Judging(
        Flows::adapters($project, [], $store, $tree(Floor::of(40))),
        JudgingRuns::settings(),
        Flows::setup(),
        $reporting(new ReporterFake()),
    )->verdict($plan, JudgingRuns::noResults($project));
    $passed = LedgerRead::ledger($store->read(Scope::pullRequest(7)))->runs()->passed();

    expect($judgement instanceof Judged ? $judgement->verdict->judgement() : $judgement)->toBe(Judgement::Passed)
        ->and($passed)->toEqual(Passed::of(Revision::ref(Flows::HEAD), 'mutation / verdict', 2)
            ->passedAt(Instant::at(new DateTimeImmutable(Configs::NOW)))
            ->judgedBy(GateRelease::of(Flows::setup()->gate))
            ->takingOwnScope(Paths::of(Path::of('src/Money.php'), Path::of('src/Held.php'))));
});

it('uses none of its own scope where the default branch proved what it took', function () use (
    $makeTree,
    $makeReporting,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();

    $project = Flows::project();
    $store = new ProofStoreFake();
    $plan = Planned::of()
        ->on(RunOn::at(Scope::pullRequest(7), Scope::branch('main')))
        ->considering(Considered::everything()->proving(Units::of(Planned::money())));
    $run = Run::of('github:1/1', Moment::at('2026-09-29T12:00:00Z'), $plan->base());
    $mutants = Flows::mutantsOf('src/Money.php');
    $store->write(Scope::branch('main'), Ledger::empty()->withProof(
        Proof::of(Digest::sha256Of('money'), Path::of('src/Money.php'), $mutants, $run),
    ));

    $judgement = new Judging(
        Flows::adapters($project, [], $store, $tree(Floor::of(50))),
        JudgingRuns::settings(),
        Flows::setup(),
        $reporting(new ReporterFake()),
    )->verdict($plan, JudgingRuns::noResults($project));

    expect(LedgerRead::ledger($store->read(Scope::pullRequest(7)))->runs()->passed())
        ->toEqual(Passed::of(Revision::ref(Flows::HEAD), 'mutation / verdict', 0)->passedAt(Instant::at(new DateTimeImmutable(Configs::NOW)))->judgedBy(GateRelease::of(Flows::setup()->gate))->judgedIn(JudgingRun::of(NotGiven::value(), '', whole: true)));
});

it('cannot judge where a unit the plan proved or carried has lost its proof', function () use (
    $makeTree,
    $makeReporting,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();

    $project = Flows::project();
    $store = new ProofStoreFake();
    $plan = Planned::of()
        ->on(RunOn::at(Scope::pullRequest(7), Scope::branch('main')))
        ->considering(
            Considered::everything()->proving(Units::of(Planned::money()))->carrying(Units::of(Planned::held())),
        );

    $judgement = new Judging(
        Flows::adapters($project, [], $store, $tree(Floor::of(100))),
        JudgingRuns::settings(),
        Flows::setup(),
        $reporting(new ReporterFake()),
    )->verdict($plan, JudgingRuns::noResults($project));

    expect($judgement)->toEqual(CannotJudge::because(<<<'SAID'
        The ledger no longer holds a proof the plan took, so these units cannot be judged:
        src/Money.php, src/Held.php
        A proof pruned, a cache replaced or `outbreak serve` gone between the plan and the verdict does this.
        Plan the run again.
        SAID))
        ->and(LedgerRead::ledger($store->read(Scope::pullRequest(7))))->toEqual(Ledger::empty());
});

it('takes a planned proof from the run\'s own scope where it has moved there from the default branch', function () use (
    $makeTree,
    $makeReporting,
): void {
    $tree = $makeTree();
    $reporting = $makeReporting();

    $project = Flows::project();
    $store = new ProofStoreFake();
    $plan = Planned::of()
        ->on(RunOn::at(Scope::pullRequest(7), Scope::branch('main')))
        ->considering(Considered::everything()->proving(Units::of(Planned::money())));
    $run = Run::of('github:1/1', Moment::at('2026-09-29T12:00:00Z'), $plan->base());
    $mutants = Flows::mutantsOf('src/Money.php');
    $store->write(Scope::pullRequest(7), Ledger::empty()->withProof(
        Proof::of(Digest::sha256Of('money'), Path::of('src/Money.php'), $mutants, $run),
    ));

    $judgement = new Judging(
        Flows::adapters($project, [], $store, $tree(Floor::of(50))),
        JudgingRuns::settings(),
        Flows::setup(),
        $reporting(new ReporterFake()),
    )->verdict($plan, JudgingRuns::noResults($project));

    expect($judgement instanceof Judged ? count($judgement->verdict->trees()->units()) : $judgement)->toBe(1)
        ->and(LedgerRead::ledger($store->read(Scope::pullRequest(7)))->runs()->passed())
        ->toEqual(Passed::of(Revision::ref(Flows::HEAD), 'mutation / verdict', 1)
            ->passedAt(Instant::at(new DateTimeImmutable(Configs::NOW)))
            ->judgedBy(GateRelease::of(Flows::setup()->gate))->judgedIn(JudgingRun::of(NotGiven::value(), '', whole: true))
            ->takingOwnScope(Paths::of(Path::of('src/Money.php'))));
});

it('carries the last result\'s mutants of a mutator the plan pruned into the unit, and writes no proof of it', function () use ($makeTree, $makeReporting, $makeJudged): void {
    $tree = $makeTree();
    $reporting = $makeReporting();
    $judged = $makeJudged();

    $project = Flows::project();
    $store = JudgingRuns::proven('money', 'money test');
    $digested = JudgingRuns::digested('money', 'money test');
    $plan = $digested->considering(
        $digested->considered()->pruning(Pruned::of(MutatorNames::of('Plus'), Paths::of(Path::of('src/Money.php')))),
    );
    $unpruned = JudgingRuns::verdictOf($judged($digested, Flows::adapters($project, [], JudgingRuns::proven('money', 'money test'), $tree(Floor::of(50))), JudgingRuns::settings(), $reporting(new ReporterFake())));
    Scratch::sweep();
    $project = Flows::project();

    $verdict = JudgingRuns::verdictOf($judged($plan, Flows::adapters($project, [], $store, $tree(Floor::of(50))), JudgingRuns::settings(), $reporting(new ReporterFake())));
    $carried = MutantId::hash(Path::of('src/Money.php'), 'Plus', 'carried kill', 0);
    $ids = array_map(static fn(JudgedMutant|JudgedKill $judged): string => $judged->mutant()->id()->value(), [...$verdict->trees()->mutants()]);

    $made = static fn(Verdict $judged): array => array_map(
        static fn(JudgedMutant|JudgedKill $mutant): string => sprintf('%s %s', $mutant->mutant()->location()->file()->value(), $mutant->mutant()->mutator()),
        [...$judged->trees()->mutants()],
    );

    $pruned = static fn(Verdict $judged): array => array_values(array_map(
        static fn(JudgedMutant|JudgedKill $mutant): string => $mutant->mutant()->id()->value(),
        array_filter([...$judged->trees()->mutants()], static fn(JudgedMutant|JudgedKill $mutant): bool => $mutant->isCarriedPruned()),
    ));

    expect($ids)->toContain($carried->value())
        ->and($made($unpruned))->toContain('src/Money.php Plus')
        ->and(array_count_values($made($verdict))['src/Money.php Plus'] ?? 0)->toBe(1)
        ->and(count($verdict->trees()->mutants()))->toBe(count($unpruned->trees()->mutants()))
        ->and(LedgerRead::ledger($store->read(Scope::branch('main')))->proofs()->has(Digest::sha256Of('money')))->toBeFalse()
        ->and([...$verdict->account()->pruning()->mutators()])->toBe(['Plus'])
        ->and($verdict->account()->pruning()->carried())->toBe(1)
        ->and($verdict->account()->pruning()->window()->mutants())->toBe(500)
        ->and($unpruned->account()->pruning()->isNone())->toBeTrue()
        ->and($pruned($verdict))->toBe([$carried->value()])
        ->and($pruned($unpruned))->toBe([])
        ->and(array_values(array_intersect_key(
            Decoded::column(JsonReport::encode($verdict), 'id', 'mutants'),
            array_filter(Decoded::column(JsonReport::encode($verdict), 'carriedPruned', 'mutants'), static fn(mixed $mark): bool => $mark === true),
        )))->toBe([$carried->value()]);
});

it('records with each proof the test files the coverage map it read says cover its file, which pruning then holds it to', function () use ($makeTree, $makeReporting, $makeJudged): void {
    $tree = $makeTree();
    $store = new ProofStoreFake();
    $plan = Planned::twoShards()
        ->digesting(Digests::of(Digest::sha256Of('mutation'))
            ->withSource(Path::of('src/Held.php'), Digest::sha256Of('held source'))
            ->withTest(Path::of('tests/HeldTest.php'), Digest::sha256Of('held test')))
        ->naming(TestNames::none()->with(TestId::of('HeldTest::doubles'), TestName::in(Path::of('tests/HeldTest.php'), 'doubles')));

    $makeJudged()($plan, Flows::adapters(Flows::project(), [], $store, $tree(Floor::of(50))), JudgingRuns::settings(), $makeReporting()(new ReporterFake()));
    $held = LedgerRead::ledger($store->read(Scope::branch('main')))->proofs()->proofFor(Digest::sha256Of('held'));
    $inputs = $held instanceof Proof ? $held->inputs() : $held;

    expect($inputs instanceof Inputs ? $inputs->testDigest(Path::of('tests/HeldTest.php')) : $inputs)->toEqual(Digest::sha256Of('held test'));
});
