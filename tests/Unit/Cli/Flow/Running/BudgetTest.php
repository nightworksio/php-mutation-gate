<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Filesystem\Directory;
use NightWorksIO\MutationGate\Cli\Flow\DecidingConfig;
use NightWorksIO\MutationGate\Cli\Flow\Handoff;
use NightWorksIO\MutationGate\Cli\Flow\Interruption;
use NightWorksIO\MutationGate\Cli\Flow\Running;
use NightWorksIO\MutationGate\Cli\Flow\Setup;
use NightWorksIO\MutationGate\Cli\Flow\ShardDeadline;
use NightWorksIO\MutationGate\Cli\Flow\Workspace;
use NightWorksIO\MutationGate\Config\Budget;
use NightWorksIO\MutationGate\Config\Controls as ControlsBuilder;
use NightWorksIO\MutationGate\Config\Reach;
use NightWorksIO\MutationGate\Config\Shards as ConfiguredShards;
use NightWorksIO\MutationGate\Config\Tests;
use NightWorksIO\MutationGate\Core\Config\Absent;
use NightWorksIO\MutationGate\Core\Config\JobStop;
use NightWorksIO\MutationGate\Core\Config\Settings;
use NightWorksIO\MutationGate\Core\Config\TestOrder;
use NightWorksIO\MutationGate\Core\Control\ControlEnd;
use NightWorksIO\MutationGate\Core\Control\ControlKind;
use NightWorksIO\MutationGate\Core\Cost\JobTimes;
use NightWorksIO\MutationGate\Core\Cost\Step;
use NightWorksIO\MutationGate\Core\Cost\StepTime;
use NightWorksIO\MutationGate\Core\Coverage\Unplaced;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\GateCommand;
use NightWorksIO\MutationGate\Core\Matrix\MatrixKind;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\OutOfTime;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Order\Enclosing;
use NightWorksIO\MutationGate\Core\Order\KillHistory;
use NightWorksIO\MutationGate\Core\Order\Kills;
use NightWorksIO\MutationGate\Core\Order\Ordering;
use NightWorksIO\MutationGate\Core\Order\Ranking;
use NightWorksIO\MutationGate\Core\Plan\Briefing;
use NightWorksIO\MutationGate\Core\Plan\ShardId;
use NightWorksIO\MutationGate\Core\Plan\ShardResult;
use NightWorksIO\MutationGate\Core\Runner\MutationRequest;
use NightWorksIO\MutationGate\Core\Runner\MutationResult;
use NightWorksIO\MutationGate\Core\Runner\Version;
use NightWorksIO\MutationGate\Core\Score\Floor;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Time\Unlimited;
use NightWorksIO\MutationGate\Core\Verdict\Warning;
use NightWorksIO\MutationGate\Core\Verdict\Warnings;
use NightWorksIO\MutationGate\Tests\Support\Configs;
use NightWorksIO\MutationGate\Tests\Support\Flows;
use NightWorksIO\MutationGate\Tests\Support\HandedMaps;
use NightWorksIO\MutationGate\Tests\Support\PeakMemoryFake;
use NightWorksIO\MutationGate\Tests\Support\Planned;
use NightWorksIO\MutationGate\Tests\Support\RunningCases;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\ScriptedRunner;
use NightWorksIO\MutationGate\Tests\Support\StoppedClock;
use NightWorksIO\MutationGate\Tests\Support\TickingClock;

afterEach(function (): void {
    Scratch::sweep();
});

$makeTicking = static fn(): Closure => RunningCases::ticking(...);
$makeTickingBy = static fn(): Closure => RunningCases::tickingBy(...);
$makeUnjudged = static fn(): Closure => RunningCases::unjudged(...);
$makeResultIn = static fn(): Closure => RunningCases::resultIn(...);
$makeStatuses = static fn(): Closure => RunningCases::statuses(...);
$makeOrderings = static fn(): Closure => RunningCases::orderings(...);

it('runs each mutant\'s likely killers first, by the kill history the plan handed the shard', function () use (
    $makeOrderings,
): void {
    $orderings = $makeOrderings();

    $project = Flows::project();
    $ranked = Ranking::of(Kills::of(TestId::of('MoneyTest::adds'), 2));
    $history = KillHistory::none()->withFunction(Enclosing::named(Path::of('src/Money.php'), 'add'), $ranked);
    new Handoff(Directory::at($project), HandedMaps::limits())->write(Planned::oneShard(), Flows::map(), $history, Unplaced::map());
    $runner = ScriptedRunner::fixture();

    new Running(Flows::adapters($project, [], $runner), Flows::settings(), Flows::setup())
        ->run(Planned::oneShard(), ShardId::of(1), Workspace::results());
    $handed = $history->onlyIn(Paths::of(Path::of('src/Money.php')));

    $ordered = Ordering::of(TestOrder::KillersFirst, $handed);

    expect($orderings($runner))->toEqual([$ordered, $ordered])
        ->and($handed)->not->toEqual(KillHistory::none());
});

it('asks the runner for every killer of each mutant where the plan records a full kill matrix, and the first otherwise', function (): void {
    $project = Flows::project();
    $full = ScriptedRunner::fixture();
    $first = ScriptedRunner::fixture();

    new Running(Flows::adapters($project, [], $full), Flows::settings(), Flows::setup())->run(
        Planned::handedIn($project, Planned::oneShard()->briefed(Briefing::standard()->recording(MatrixKind::Full))),
        ShardId::of(1),
        Workspace::results(),
    );
    new Running(Flows::adapters($project, [], $first), Flows::settings(), Flows::setup())
        ->run(Planned::handedIn($project, Planned::oneShard()), ShardId::of(1), Workspace::results());
    $matrices = static fn(ScriptedRunner $runner): array => array_map(
        static fn(MutationRequest $request): MatrixKind => $request->search()->matrix(),
        $runner->requests(),
    );

    expect($matrices($full))->toBe([MatrixKind::Full, MatrixKind::Full])
        ->and($matrices($first))->toBe([MatrixKind::FirstKiller, MatrixKind::FirstKiller]);
});

it('runs the tests in the runner\'s own order where tests.order says so', function () use ($makeOrderings): void {
    $orderings = $makeOrderings();

    $project = Flows::project();
    $runner = ScriptedRunner::fixture();

    new Running(Flows::adapters($project, [], $runner), Flows::settings(Tests::inRunnerOrder()), Flows::setup())
        ->run(Planned::handedIn($project, Planned::oneShard()), ShardId::of(1), Workspace::results());

    $own = Ordering::of(TestOrder::Runner, KillHistory::none());

    expect($orderings($runner))->toEqual([$own, $own]);
});

it('orders a shard handed no kill history as though nothing was killed yet, and warns of nothing', function () use (
    $makeResultIn,
    $makeOrderings,
): void {
    $resultIn = $makeResultIn();
    $orderings = $makeOrderings();

    $project = Flows::project();
    $plan = Planned::handedIn($project, Planned::oneShard());
    unlink(sprintf('%s/.mutation-gate/coverage/shard-1/killers.json', $project));
    $runner = ScriptedRunner::fixture();

    new Running(Flows::adapters($project, [], $runner), Flows::settings(), Flows::setup())
        ->run($plan, ShardId::of(1), Workspace::results());
    $result = $resultIn($project, 1);

    $cold = Ordering::of(TestOrder::KillersFirst, KillHistory::none());

    expect($orderings($runner))->toEqual([$cold, $cold])
        ->and($result instanceof ShardResult ? $result->warnings() : $result)->toEqual(Warnings::none())
        ->and($result instanceof ShardResult ? $result->outcome() : $result)->toBeInstanceOf(MutationResult::class);
});

it('judges a shard whose kill history cannot be read without it, and warns of it', function () use (
    $makeResultIn,
    $makeStatuses,
    $makeOrderings,
): void {
    $resultIn = $makeResultIn();
    $statuses = $makeStatuses();
    $orderings = $makeOrderings();

    $project = Flows::project();
    $plan = Planned::handedIn($project, Planned::oneShard());
    Scratch::write($project, '.mutation-gate/coverage/shard-1/killers.json', '{"format": 1, "tests": 3}');
    $runner = ScriptedRunner::fixture();

    new Running(Flows::adapters($project, [], $runner), Flows::settings(), Flows::setup())
        ->run($plan, ShardId::of(1), Workspace::results());
    $result = $resultIn($project, 1);
    $warnings = $result instanceof ShardResult ? [...$result->warnings()] : [];

    $cold = Ordering::of(TestOrder::KillersFirst, KillHistory::none());

    expect($orderings($runner))->toEqual([$cold, $cold])
        ->and($statuses($result))->not->toBeEmpty()
        ->and($warnings)->toHaveCount(1)
        ->and($warnings[0] ?? null)->toBeInstanceOf(Warning::class)
        ->and(($warnings[0] ?? null)?->text())
        ->toStartWith('Shard 1 ran its tests without the kill history the plan handed it. A kill history cannot be read: ');
});

it('keeps what the runner warned of in each invocation, before the shard\'s own warnings', function () use ($makeResultIn): void {
    $resultIn = $makeResultIn();

    $project = Flows::project();
    $plan = Planned::handedIn($project, Planned::oneShard());
    Scratch::write($project, '.mutation-gate/coverage/shard-1/killers.json', '{"format": 1, "tests": 3}');
    $warned = static fn(string $text): MutationResult => MutationResult::of(Mutants::none(), 0)
        ->withWarnings(Warnings::of(Warning::that($text)));
    $runner = ScriptedRunner::fixture()->answeringInTurn($warned('held'), $warned('rest'));

    new Running(Flows::adapters($project, [], $runner), Flows::settings(), Flows::setup())
        ->run($plan, ShardId::of(1), Workspace::results());
    $result = $resultIn($project, 1);
    $texts = array_map(
        static fn(Warning $warning): string => $warning->text(),
        $result instanceof ShardResult ? [...$result->warnings()] : [],
    );

    expect(array_slice($texts, 0, 2))->toBe(['held', 'rest'])
        ->and($texts)->toHaveCount(3)
        ->and($texts[2] ?? '')->toStartWith('Shard 1 ran its tests without the kill history');
});

it('runs every batch that fits a budget with the time left, leaving nothing unjudged', function () use ($makeResultIn, $makeUnjudged): void {
    $resultIn = $makeResultIn();
    $unjudged = $makeUnjudged();

    $project = Flows::project();
    $runner = ScriptedRunner::fixture();
    $setup = new Setup(
        Absent::setting(),
        Version::of('nightworksio/mutation-gate', '1.0.0', 'gate'),
        Digest::sha256Of('installed'),
        new StoppedClock('2026-09-30T12:00:00Z'),
        new PeakMemoryFake(NotGiven::value()),
        DecidingConfig::unread(),
        GateCommand::installed(),
    );

    new Running(Flows::adapters($project, [], $runner), Flows::settings(ControlsBuilder::killsUncontrolled(), Budget::of('2s')), $setup)
        ->run(Planned::handedIn($project, Planned::oneShard()), ShardId::of(1), Workspace::results());

    expect(array_map(
        static fn(MutationRequest $request): array => [
            array_map(static fn(Path $file): string => $file->value(), [...$request->files()]),
            $request->deadline(),
        ],
        $runner->requests(),
    ))->toEqual([[['src/Money.php'], Seconds::of(2.0)], [['src/Held.php'], Seconds::of(2.0)]])
        ->and($unjudged($resultIn($project, 1)))->toBe([]);
});

it('starts no unit a budget has no room to control the kills of after its mutants', function () use ($makeResultIn, $makeUnjudged): void {
    $resultIn = $makeResultIn();
    $unjudged = $makeUnjudged();

    $project = Flows::project();
    $runner = ScriptedRunner::fixture();

    new Running(Flows::adapters($project, [], $runner), Flows::settings(Budget::of('2s')), RunningCases::tickingBy(0))
        ->run(Planned::handedIn($project, Planned::oneShard()), ShardId::of(1), Workspace::results());

    expect($runner->requests())->toBe([])
        ->and($unjudged($resultIn($project, 1)))->toBe(['src/Money.php', 'src/Held.php']);
});

it('starts nothing a budget has no room for, and leaves every unit unjudged', function () use ($makeResultIn, $makeUnjudged, $makeStatuses): void {
    $resultIn = $makeResultIn();
    $unjudged = $makeUnjudged();
    $statuses = $makeStatuses();

    $project = Flows::project();
    $runner = ScriptedRunner::fixture();
    $setup = new Setup(
        Absent::setting(),
        Version::of('nightworksio/mutation-gate', '1.0.0', 'gate'),
        Digest::sha256Of('installed'),
        new StoppedClock('2026-09-30T12:00:00Z'),
        new PeakMemoryFake(NotGiven::value()),
        DecidingConfig::unread(),
        GateCommand::installed(),
    );

    new Running(Flows::adapters($project, [], $runner), Flows::settings(Budget::of('1s')), $setup)
        ->run(Planned::handedIn($project, Planned::oneShard()), ShardId::of(1), Workspace::results());
    $result = $resultIn($project, 1);

    expect($runner->requests())->toBe([])
        ->and($unjudged($result))->toBe(['src/Money.php', 'src/Held.php'])
        ->and($statuses($result))->toBe([]);
});

it('asks the runner to stop a shard named at its target less its setup, wind-down and margin, at shards.jobLimit or a budget that comes first, starting a unit whatever its estimate', function (Settings $settings, float $seconds): void {
    $project = Flows::project();
    $runner = ScriptedRunner::fixture();

    new Running(Flows::adapters($project, [], $runner), $settings, Flows::setup())
        ->run(Planned::handedIn($project, Planned::oneShard()), ShardId::of(1), Workspace::results());

    expect($runner->requests()[0]->deadline())->toEqual(Seconds::of($seconds));
})->with([
    'the limit' => [fn(): Settings => Flows::settings(ConfiguredShards::target('2h'), ConfiguredShards::jobLimit('1h')), 3600.0],
    'the limit before a later budget' => [fn(): Settings => Flows::settings(ConfiguredShards::target('2h'), ConfiguredShards::jobLimit('1h'), Budget::of('90m')), 3600.0],
    'a limit alone, no target set' => [fn(): Settings => Flows::settings(ConfiguredShards::jobLimit('1h')), 3600.0],
    'a target before a limit' => [fn(): Settings => Flows::settings(ConfiguredShards::target('10m'), ConfiguredShards::jobLimit('1h')), 600.0 - 60.0 - JobStop::WIND_DOWN_SECONDS - 45.0],
    'a limit with no room for its first unit' => [fn(): Settings => Flows::settings(ConfiguredShards::jobLimit('1s')), 1.0],
    'the default' => [fn(): Settings => Flows::settings(), 600.0 - 60.0 - JobStop::WIND_DOWN_SECONDS - 45.0],
]);

it('leaves what a runner that could not judge had left, past shards.jobLimit, and cannot judge one before it', function (string $limit, bool $judged): void {
    $project = Flows::project();
    $runner = ScriptedRunner::fixture()->refusing('The runner stopped.');

    new Running(Flows::adapters($project, [], $runner), Flows::settings(ConfiguredShards::jobLimit($limit)), RunningCases::tickingBy(60))
        ->run(Planned::handedIn($project, Planned::oneShard()), ShardId::of(1), Workspace::results());
    $result = RunningCases::resultIn($project, 1);

    expect($result instanceof ShardResult && $result->outcome() instanceof MutationResult)->toBe($judged);
})->with([
    'past it' => ['1s', true],
    'before it' => ['5h', false],
]);

it('starts no unit once shards.jobLimit passed, leaving each unit unjudged, whether or not the run stops at a doom', function (Reach $reach, string $limit, int $tick, array $requested, array $unjudged): void {
    $project = Flows::project();
    $runner = ScriptedRunner::fixture();

    new Running(Flows::adapters($project, [], $runner, RunningCases::floored(Floor::whole())), Flows::settings($reach, ConfiguredShards::jobLimit($limit)), RunningCases::tickingBy($tick))
        ->run(Planned::handedIn($project, RunningCases::onPullRequest(Planned::oneShard())), ShardId::of(1), Workspace::results());

    expect(array_map(static fn(MutationRequest $request): array => array_map(static fn(Path $file): string => $file->value(), [...$request->files()]), $runner->requests()))
        ->toBe($requested)
        ->and(RunningCases::unjudged(RunningCases::resultIn($project, 1)))->toBe($unjudged);
})->with([
    'judging on, passed' => [fn(): Reach => Reach::failFastOff(), '1h', 3600, [], ['src/Held.php', 'src/Money.php']],
    'judging on, ahead' => [fn(): Reach => Reach::failFastOff(), '5h', 1, [['src/Held.php'], ['src/Money.php']], []],
    'stopping at a doom, passed' => [fn(): Reach => Reach::failFastStopping(), '1h', 3600, [], ['src/Money.php', 'src/Held.php']],
    'stopping at a doom, ahead' => [fn(): Reach => Reach::failFastStopping(), '5h', 1, [['src/Money.php']], ['src/Held.php']],
]);

it('sets a run with no shard named no deadline from shards.jobLimit', function (): void {
    $project = Flows::project();
    $running = new Running(Flows::adapters($project, [], ScriptedRunner::fixture()), Flows::settings(ConfiguredShards::jobLimit('1s')), Flows::setup());

    expect($running->deadline())->toBeInstanceOf(Unlimited::class);
});

it('stops before the batch after the one an interruption arrived in, leaving the units no batch took unjudged', function () use (
    $makeResultIn,
    $makeUnjudged,
): void {
    $resultIn = $makeResultIn();
    $unjudged = $makeUnjudged();

    $project = Flows::project();
    $runner = ScriptedRunner::fixture();
    $setup = new Setup(
        Absent::setting(),
        Version::of('nightworksio/mutation-gate', '1.0.0', 'gate'),
        Digest::sha256Of('installed'),
        new StoppedClock('2026-09-30T12:00:00Z'),
        new PeakMemoryFake(NotGiven::value()),
        DecidingConfig::unread(),
        GateCommand::installed(),
    );
    $looks = 0;
    $arrived = Interruption::when(static function () use (&$looks): bool {
        ++$looks;

        return $looks > 1;
    });

    new Running(Flows::adapters($project, [], $runner), Flows::settings(ControlsBuilder::killsUncontrolled(), Budget::of('2s')), $setup)
        ->interrupted($arrived)
        ->run(Planned::handedIn($project, Planned::oneShard()), ShardId::of(1), Workspace::results());

    expect(array_map(
        static fn(MutationRequest $request): array => array_map(static fn(Path $file): string => $file->value(), [...$request->files()]),
        $runner->requests(),
    ))->toEqual([['src/Money.php']])
        ->and($unjudged($resultIn($project, 1)))->toBe(['src/Held.php']);
});

it('leaves the steps its time went to in its result, the runner\'s own and those around it, each from when the shard began', function () use (
    $makeTicking,
    $makeResultIn,
): void {
    $ticking = $makeTicking();
    $resultIn = $makeResultIn();

    $project = Flows::project();
    $plan = Planned::handedIn($project, Planned::oneShard());

    new Running(Flows::adapters($project, [], ScriptedRunner::fixture()), Flows::settings(), $ticking())
        ->run($plan, ShardId::of(1), Workspace::results());
    $result = $resultIn($project, 1);
    $steps = $result instanceof ShardResult ? array_map(
        static fn(StepTime $step): array => [$step->step(), $step->count()],
        [...$result->measured()->steps()],
    ) : $result;
    $since = $result instanceof ShardResult ? array_map(
        static fn(StepTime $step): float => $step->since()->seconds(),
        [...$result->measured()->steps()],
    ) : [];
    $ordered = $since;
    sort($ordered);

    expect($steps)->toBe([
        [Step::HeldCoverage, 1],
        [Step::Mutation, 1],
        [Step::Equivalence, 1],
        [Step::StaticCheck, 1],
        [Step::Survivors, 1],
        [Step::Mutation, 4],
        [Step::Equivalence, 1],
        [Step::StaticCheck, 1],
        [Step::Survivors, 1],
        [Step::Controls, 2],
    ])
        ->and($since)->toBe($ordered);
});

it('leaves in its controls step what asked for each control, its tests and how it ended', function () use (
    $makeTicking,
    $makeResultIn,
): void {
    $ticking = $makeTicking();
    $resultIn = $makeResultIn();

    $project = Flows::project();

    new Running(Flows::adapters($project, [], ScriptedRunner::fixture()), Flows::settings(), $ticking())
        ->run(Planned::handedIn($project, Planned::oneShard()), ShardId::of(1), Workspace::results());
    $result = $resultIn($project, 1);
    $controls = [];

    foreach ($result instanceof ShardResult ? $result->measured()->steps() : [] as $step) {
        foreach ($step->controls() as $control) {
            $controls[] = [
                $step->step(),
                array_map(static fn(ControlKind $kind): string => $kind->value, [...$control->kinds()]),
                $control->tests(),
                $control->end(),
            ];
        }
    }

    expect($controls)->toBe([
        [Step::Controls, ['timeout'], 1, ControlEnd::Passed],
        [Step::Controls, ['kills'], 1, ControlEnd::Passed],
    ]);
});

it('leaves the units no batch took unjudged, and each survivor it had no time to confirm', function () use (
    $makeTickingBy,
    $makeResultIn,
    $makeUnjudged,
): void {
    $tickingBy = $makeTickingBy();
    $resultIn = $makeResultIn();
    $unjudged = $makeUnjudged();

    $project = Flows::project();
    $runner = ScriptedRunner::fixture();

    new Running(Flows::adapters($project, [], $runner), Flows::settings(ControlsBuilder::killsUncontrolled(), Budget::of('45s')), $tickingBy(10))
        ->run(Planned::handedIn($project, Planned::oneShard()), ShardId::of(1), Workspace::results());
    $result = $resultIn($project, 1);
    $outcome = $result instanceof ShardResult ? $result->outcome() : $result;
    $survivor = array_values(array_filter(
        $outcome instanceof MutationResult ? [...$outcome->mutants()] : [],
        static fn(Mutant $mutant): bool => $mutant->nativeId() === 'GreaterThan-16',
    ));

    expect(count($runner->requests()))->toBe(1)
        ->and($runner->requests()[0]->deadline())->toEqual(Seconds::of(5.0))
        ->and($runner->retries())->toBe([])
        ->and($unjudged($result))->toBe(['src/Held.php'])
        ->and($survivor[0]->status())->toBe(MutantStatus::Unjudged)
        ->and($survivor[0]->reason())->toEqual(OutOfTime::BeforeConfirming->reason());
});

it('leaves a batch unjudged whose runner stopped at the deadline, and cannot judge one that failed before it', function (
    int $step,
    array $left,
    bool $judged,
) use ($makeTickingBy, $makeResultIn, $makeUnjudged): void {
    $tickingBy = $makeTickingBy();
    $resultIn = $makeResultIn();
    $unjudged = $makeUnjudged();

    $project = Flows::project();
    $runner = ScriptedRunner::fixture()->refusing('Pest was stopped at its deadline before it had made its mutants.');

    new Running(Flows::adapters($project, [], $runner), Flows::settings(ControlsBuilder::killsUncontrolled(), Budget::of('25s')), $tickingBy($step))
        ->run(Planned::handedIn($project, Planned::oneShard()), ShardId::of(1), Workspace::results());
    $result = $resultIn($project, 1);

    expect($runner->requests())->toHaveCount(1)
        ->and($unjudged($result))->toBe($left)
        ->and($result instanceof ShardResult && $result->outcome() instanceof MutationResult)->toBe($judged);
})->with([
    'stopped at the deadline' => [5, ['src/Money.php', 'src/Held.php'], true],
    'failed before it' => [1, [], false],
]);

it('records what its job measured of its own time: the platform, none where no runner names itself, the setup since the job began, and how long past its stop it came to its result', function (): void {
    $project = Flows::project();
    $began = new DateTimeImmutable(Configs::NOW)->getTimestamp() - 40;
    $environment = [ShardDeadline::JOB_STARTED => (string) $began];

    new Running(Flows::adapters($project, $environment, ScriptedRunner::fixture()), Flows::settings(), Flows::setup())
        ->run(Planned::handedIn($project, Planned::oneShard()), ShardId::of(1), Workspace::results());
    $onTime = RunningCases::resultIn($project, 1);
    $late = Flows::project();
    new Running(Flows::adapters($late, [], ScriptedRunner::fixture()), Flows::settings(ConfiguredShards::jobLimit('1s')), Flows::setupAt(new TickingClock(Configs::NOW, 5)))
        ->run(Planned::handedIn($late, Planned::oneShard()), ShardId::of(1), Workspace::results());
    $past = RunningCases::resultIn($late, 1);
    $nameless = Flows::project();
    new Running(Flows::adapters($nameless, $environment, ScriptedRunner::fixture()->unnamed('No runner says what it is.')), Flows::settings(), Flows::setup())
        ->run(Planned::handedIn($nameless, Planned::oneShard()), ShardId::of(1), Workspace::results());
    $unnamed = RunningCases::resultIn($nameless, 1);

    expect($unnamed instanceof ShardResult ? $unnamed->measured()->job()->platform() : $unnamed)->toBe('')
        ->and($onTime instanceof ShardResult ? $onTime->measured()->job() : $onTime)
        ->toEqual(JobTimes::of(Digest::of('php')->value(), Seconds::of(40.0), NotGiven::value(), NotGiven::value()))
        ->and($past instanceof ShardResult ? $past->measured()->job()->setup() : $past)->toBeInstanceOf(NotGiven::class)
        ->and($past instanceof ShardResult ? $past->measured()->job()->windDown() : $past)->toBeInstanceOf(Seconds::class);
});
