<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Config\Definition;
use NightWorksIO\MutationGate\Core\Config\Effect;
use NightWorksIO\MutationGate\Core\Config\Invalid;
use NightWorksIO\MutationGate\Core\Config\Layer;
use NightWorksIO\MutationGate\Core\Config\Local;
use NightWorksIO\MutationGate\Core\Config\Problem;
use NightWorksIO\MutationGate\Core\Config\ProjectRoot;
use NightWorksIO\MutationGate\Core\Format\Json;
use NightWorksIO\MutationGate\Core\Migration\Migration;
use NightWorksIO\MutationGate\Core\Migration\Migrations;
use NightWorksIO\MutationGate\Core\Migration\Rename;
use NightWorksIO\MutationGate\Core\Runner\MemoryCap;
use NightWorksIO\MutationGate\Core\Time\Budgets;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Tests\Support\Tree;

it('ships the JSON Schema config:schema prints', function (): void {
    // Regenerate with: vendor/bin/mutation-gate config:schema > resources/mutation-gate.schema.json
    expect((string) file_get_contents(Tree::at('resources/mutation-gate.schema.json')))
        ->toBe(sprintf("%s\n", Definition::schema()));
});

it('writes JSON Schema draft 2020-12, published where the configuration reference says', function (): void {
    $schema = json_decode(Definition::schema(), associative: true);

    expect(is_array($schema) ? [$schema['$schema'], $schema['$id'], $schema['type']] : [])->toBe([
        'https://json-schema.org/draft/2020-12/schema',
        'https://raw.githubusercontent.com/nightworksio/php-mutation-gate/v0.1/resources/mutation-gate.schema.json',
        'object',
    ]);
});

it('lets a config file leave the runner for zero-config to find', function (): void {
    $schema = json_decode(Definition::schema(), associative: true);

    expect(is_array($schema) && array_key_exists('required', $schema))->toBeFalse()
        ->and(is_array($schema) && is_array($schema['properties']) ? array_keys($schema['properties']) : [])
        ->toContain('runner');
});

it('declares reach.fixtures in the schema as a list of globs, empty where it is left out', function (): void {
    $schema = json_decode(Definition::schema(), associative: true);
    $reach = is_array($schema) && is_array($schema['properties']) && is_array($schema['properties']['reach']) ? $schema['properties']['reach'] : [];

    expect(is_array($reach['properties']) ? $reach['properties']['fixtures'] : [])->toBe([
        'type' => 'array',
        'items' => ['type' => 'string', 'minLength' => 1],
        'default' => [],
    ])->and($reach['additionalProperties'])->toBeFalse();
});

it('declares every setting as affecting results, as deciding how the gate runs, as judging or reporting only, or as affecting the units it matches', function (): void {
    $results = Effect::AffectsResults;
    $decides = Effect::DecidesHowTheGateRuns;
    $judges = Effect::JudgesOrReportsOnly;
    $matching = Effect::AffectsMatchingUnits;

    // ADR-0007: what affects results is in a proof's key, and
    // every other setting is left out of it. ADR-0005: a change
    // to any setting but one that only judges or reports reaches everything,
    // so each judge here was reviewed as unable to change a proof or a reach.
    expect(Definition::effects())->toBe([
        '$schema' => $judges,
        'extensions' => $results,
        'preset' => $decides,
        'runner' => $results,
        'runner.withhold' => $results,
        'runner.memory' => $results,
        'runner.workers' => $results,
        'runner.pathRules' => $results,
        'runner.recycleAfter' => $judges,
        'runner.warmSlack' => $judges,
        'runner.poll' => $judges,
        'runner.processes' => $judges,
        'runner.workerWait' => $judges,
        'runner.deadlineGrace' => $judges,
        'treeSource' => $results,
        'treeSource.with.fallback' => $results,
        'trees[].path' => $results,
        'trees[].floor' => $judges,
        'trees[].reason' => $judges,
        'trees[].exclude' => $results,
        'newCode.floor' => $judges,
        'newCode.alone' => $judges,
        'security.floor' => $judges,
        'uncovered' => $judges,
        'baseline.path' => $judges,
        'baseline.improvement' => $judges,
        'owners.floors' => $judges,
        'owners.mention' => $judges,
        'versionControl' => $decides,
        'packages' => $results,
        'reach.everything' => $decides,
        'reach.lockPackages' => $decides,
        'reach.lockMoves' => $decides,
        'reach.changedTests' => $decides,
        'reach.fixtures' => $decides,
        'reach.defaultBranchSince' => $decides,
        'holds.hotPath' => $judges,
        'holds.fewestTests' => $judges,
        'holds.coverage' => $results,
        'run.full' => $decides,
        'run.failFast' => $judges,
        'run.failFastWaits' => $judges,
        'shards.seconds' => $judges,
        'shards.max' => $judges,
        'shards.learnedFrom' => $judges,
        'shards.target' => $judges,
        'shards.setup' => $judges,
        'shards.cutAt' => $judges,
        'shards.jobLimit' => $judges,
        'shards.pull' => $judges,
        'shards.progress' => $judges,
        'shards.margin' => $judges,
        'shards.tail' => $judges,
        'shards.fill' => $judges,
        'shards.confirm' => $judges,
        'plan.chunkMinutes' => $judges,
        'plan.provingRange' => $decides,
        'timing.newest' => $judges,
        'timing.startUpSamples' => $judges,
        'timing.planSteps' => $judges,
        'costs.secondsPerLine' => $judges,
        'costs.perRunnerMinute' => $judges,
        'costs.perRunnerMinute.amount' => $judges,
        'costs.perRunnerMinute.currency' => $judges,
        'costs.savingsWindow' => $judges,
        'costs.model' => $judges,
        'costs.testsBeforeAKill' => $judges,
        'costs.surviving' => $judges,
        'costs.shardOverhead' => $judges,
        'costs.mode' => $judges,
        'processes.group' => $judges,
        'processes.contain' => $decides,
        'processes.memory' => $decides,
        'processes.pids' => $decides,
        'ci.plan' => $decides,
        'ci.defaultBranch' => $decides,
        'ci.check' => $decides,
        'ci.schedule' => $judges,
        'ci.gitlab.template' => $results,
        'ci.buildkite.step' => $results,
        'ci.buildkite.definition' => $results,
        'ci.azure.definition' => $results,
        'ci.bitbucket.definition' => $results,
        'ci.jenkins.definition' => $results,
        'reuse.identical' => $decides,
        'reuse.forks' => $decides,
        'reuse.ownScopeProofs' => $decides,
        'reuse.delta' => $decides,
        'reuse.environment' => $decides,
        'reuse.passes' => $judges,
        'proofs.store' => $decides,
        'proofs.store.with.path' => $decides,
        'proofs.store.with.bucket' => $decides,
        'proofs.store.with.prefix' => $decides,
        'proofs.store.with.region' => $decides,
        'proofs.store.with.endpoint' => $decides,
        'proofs.store.with.insecureEndpoint' => $decides,
        'proofs.store.with.publicUrl' => $decides,
        'proofs.store.with.account' => $decides,
        'proofs.store.with.container' => $decides,
        'proofs.store.with.publicContainer' => $decides,
        'proofs.ignore' => $decides,
        'proofs.write' => $decides,
        'proofs.copies' => $decides,
        'proofs.ownScope' => $results,
        'proofs.compression' => $judges,
        'proofs.compressionLevel' => $judges,
        'proofs.keep.killers' => $judges,
        'proofs.keep.bases' => $judges,
        'proofs.keep.proofs' => $judges,
        'proofs.keep.functions' => $judges,
        'proofs.keep.kills' => $judges,
        'proofs.keep.runs' => $judges,
        'proofs.limits.ledger.packed' => $judges,
        'proofs.limits.ledger.unpacked' => $judges,
        'proofs.limits.map.packed' => $judges,
        'proofs.limits.map.unpacked' => $judges,
        'proofs.limits.handoff.packed' => $judges,
        'proofs.limits.handoff.unpacked' => $judges,
        'proofs.limits.read' => $judges,
        'budget' => $judges,
        'timeouts.mode' => $judges,
        'timeouts.headroom' => $judges,
        'timeouts.seconds' => $results,
        'timeouts.most' => $results,
        'timeouts.multiple' => $results,
        'timeouts.tighter.mutators' => $results,
        'timeouts.tighter.floor' => $results,
        'timeouts.perTest' => $results,
        'timeouts.testFloor' => $results,
        'timeouts.controlMost' => $results,
        'timeouts.startUp' => $results,
        'timeouts.startUpMultiple' => $results,
        'timeouts.learned.percentile' => $results,
        'timeouts.learned.least' => $results,
        'timeouts.learned.most' => $results,
        'timeouts.heavyFill' => $judges,
        'timeouts.heavyParts' => $results,
        'timeouts.parts' => $results,
        'timeouts.startUpAtPlan' => $judges,
        'timeouts.heavyBeside' => $judges,
        'flaky.confirmSurvivors' => $results,
        'flaky.killControls' => $results,
        'tests.order' => $results,
        'tests.suites' => $results,
        'tests.holding' => $results,
        'survivorsFirst.max' => $judges,
        'survivorsFirst.budget' => $judges,
        'survivorsFirst.shards' => $judges,
        'ignores.entries' => $judges,
        'ignores.entries[].mutant' => $judges,
        'ignores.entries[].path' => $judges,
        'ignores.entries[].mutator' => $judges,
        'ignores.entries[].reason' => $judges,
        'ignores.entries[].expires' => $judges,
        'ignores.maxDays' => $judges,
        'ignores.native' => $judges,
        'ignores.notice' => $judges,
        'equivalence.static' => $judges,
        'reports' => $judges,
        'reports[].with.urlEnv' => $judges,
        'reports[].with.url' => $judges,
        'reports[].with.timeout' => $judges,
        'reports[].with.longestWait' => $judges,
        'reports[].with.survivors' => $judges,
        'reports[].with.lineLength' => $judges,
        'reports[].with.secretEnv' => $judges,
        'reports[].with.tests' => $judges,
        'reports[].with.files' => $judges,
        'reports[].with.endpoint' => $judges,
        'reports[].with.only' => $judges,
        'reports[].with.tokenEnv' => $judges,
        'reports[].with.token' => $judges,
        'reports[].with.comment' => $judges,
        'reports[].with.comment.sections' => $judges,
        'reports[].with.comment.open' => $judges,
        'reports[].with.comment.states' => $judges,
        'reports[].with.comment.on' => $judges,
        'reports[].with.comment.mode' => $judges,
        'reports[].with.comment.passing' => $judges,
        'reports[].with.comment.try' => $judges,
        'reports[].with.comment.reproduce' => $judges,
        'reports[].with.comment.drafts' => $judges,
        'reports[].with.comment.sampled' => $judges,
        'reports[].with.comment.cutShort' => $judges,
        'reports[].with.comment.survivors.most' => $judges,
        'reports[].with.comment.survivors.lines' => $judges,
        'reports[].with.comment.survivors.detail' => $judges,
        'reports[].with.comment.security.most' => $judges,
        'reports[].with.comment.unjudged.most' => $judges,
        'reports[].with.comment.ignored.most' => $judges,
        'reports[].with.comment.heatmap.most' => $judges,
        'reports[].with.comment.text.most' => $judges,
        'reports[].with.identity' => $judges,
        'reports[].with.colors' => $judges,
        'reports[].with.logo' => $judges,
        'reports[].with.commit' => $judges,
        'reports[].with.trendKept' => $judges,
        'suggest.enabled' => $judges,
        'suggest.emptyHolding' => $judges,
        'suggest.idle.judged' => $judges,
        'suggest.idle.survivors' => $judges,
        'suggest.idle.share' => $judges,
        'suggest.ignored.share' => $judges,
        'suggest.ignored.mutants' => $judges,
        'suggest.timeouts.cluster' => $judges,
        'suggest.looseValues' => $judges,
        'heatmap.files' => $judges,
        'heatmap.methods' => $judges,
        'digest.tests' => $judges,
        'outputs.verdictOnly' => $judges,
        'outputs.automatic' => $judges,
        'outputs.actionReports' => $judges,
        'outputs.costs' => $judges,
        'outputs.costReport' => $judges,
        'outputs.costliest' => $judges,
        'comment.sections' => $judges,
        'comment.open' => $judges,
        'comment.states' => $judges,
        'comment.on' => $judges,
        'comment.mode' => $judges,
        'comment.passing' => $judges,
        'comment.try' => $judges,
        'comment.reproduce' => $judges,
        'comment.drafts' => $judges,
        'comment.sampled' => $judges,
        'comment.cutShort' => $judges,
        'comment.survivors.most' => $judges,
        'comment.survivors.lines' => $judges,
        'comment.survivors.detail' => $judges,
        'comment.security.most' => $judges,
        'comment.unjudged.most' => $judges,
        'comment.ignored.most' => $judges,
        'comment.heatmap.most' => $judges,
        'comment.text.most' => $judges,
        'badge.colors' => $judges,
        'badge.logo' => $judges,
        'badge.trendKept' => $judges,
        'dashboard.topic' => $judges,
        'dashboard.repositories' => $judges,
        'pest.patch' => $results,
        'pest.canary' => $results,
        'pest.bootTail' => $results,
        'pest.workerOpcache' => $results,
        'pest.schemata' => $results,
        'pest.bootMutants' => $results,
        'pest.bootChunks' => $judges,
        'pest.narrowedKills' => $results,
        'pest.longFilter' => $results,
        'pest.preloaded' => $results,
        'pest.childProcesses' => $results,
        'pest.childCoverage' => $results,
        'pest.pcovKept' => $results,
        'pest.trials' => $results,
        'pest.valueReaders' => $results,
        'pest.narrow' => $results,
        'pest.freshOrder' => $judges,
        'pest.freshRace' => $judges,
        'pest.shardScan' => $judges,
        'pest.readyAtPlan' => $judges,
        'pest.makeSideBySide' => $judges,
        'pest.longestFirst' => $judges,
        'pest.remember' => $judges,
        'pest.overlapSteps' => $judges,
        'pest.switchGuard' => $judges,
        'pest.pcovOff' => $judges,
        'pest.xdebugOff' => $judges,
        'controls.kills' => $results,
        'controls.memory' => $results,
        'mutants.duplicates' => $results,
        'splitStream.enabled' => $results,
        'splitStream.children' => $results,
        'splitStream.changeCheck' => $results,
        'splitStream.killersFirst' => $results,
        'splitStream.sharding' => $results,
        'splitStream.killerStreams' => $results,
        'splitStream.early' => $decides,
        'splitStream.bootOnce' => $results,
        'splitStream.reconnect' => $results,
        'splitStream.judging' => $results,
        'splitStream.fallbackOwnRun' => $results,
        'splitStream.coveringTestsOnly' => $results,
        'splitStream.parentDeadline' => Effect::DecidesHowTheGateRuns,
        'splitStream.deadlineBackoff' => Effect::DecidesHowTheGateRuns,
        'splitStream.slowdownCarry' => Effect::DecidesHowTheGateRuns,
        'splitStream.firstFork' => Effect::DecidesHowTheGateRuns,
        'splitStream.partsPerProcess' => Effect::DecidesHowTheGateRuns,
        'splitStream.reachableOnly' => Effect::DecidesHowTheGateRuns,
        'splitStream.earlyVerdicts' => Effect::DecidesHowTheGateRuns,
        'staticCheck.tool' => $results,
        'staticCheck.config' => $results,
        'staticCheck.seconds' => $results,
        'staticCheck.before' => $judges,
        'staticCheck.testsTime' => $judges,
        'staticCheck.opcache.batch' => $judges,
        'staticCheck.opcache.limit' => $judges,
        'staticCheck.opcache.kept' => $judges,
        'staticCheck.dependents' => $judges,
        'staticCheck.preCheckAfter' => $judges,
        'staticCheck.php' => $judges,
        'staticCheck.after' => $results,
        'staticCheck.turbo' => $judges,
        'staticCheck.warmAtPlan' => $judges,
        'pruning.enabled' => $results,
        'pruning.window' => $results,
        'pruning.audit' => $judges,
        'sampling.confidence' => $judges,
        'sampling.margin' => $judges,
        'sampling.minUnits' => $judges,
        'sampling.seed' => $judges,
        'sampling.auto' => $judges,
        'sampling.autoRuns' => $judges,
        'sampling.top' => $judges,
        'mutators.sets' => $results,
        'mutators.except' => $results,
        'triage.fewest' => $judges,
        'local.watchBudget' => $judges,
        'local.prePushBudget' => $judges,
        'local.serveIdle' => $judges,
        'local.serveStart' => $judges,
        'local.serveStartWait' => $judges,
        'local.inferSubsumed' => $judges,
        'local.watchPoll' => $judges,
        'local.memoryHeadroom' => $judges,
        'local.serveRequest' => $judges,
        'local.quick' => $judges,
        'local.cancelByUnit' => $judges,
        'local.rounds' => $judges,
        'local.fromMap' => $judges,
        'local.cpu' => $judges,
        'local.workers' => $judges,
        'local.priority' => $judges,
        'local.macosClass' => $judges,
        'local.linuxNice' => $judges,
        'local.windowsClass' => $judges,
        'local.onBattery' => $judges,
        'local.childWait' => $judges,
        'local.watchStatus' => $judges,
        'local.coverageAlone' => $judges,
        'local.sizedPools' => $judges,
        'local.listOnce' => $judges,
        'local.streamBatches' => $judges,
        'local.recordLines' => $judges,
        'local.siteHits' => $judges,
        'local.changeOnly' => $judges,
        'outbreak.enabled' => $judges,
        'outbreak.binary' => $judges,
        'outbreak.timeout' => $judges,
        'outbreak.threads' => $judges,
        'outbreak.cache.store' => $decides,
        'outbreak.cache.registry' => $decides,
        'outbreak.cache.trust' => $decides,
        'outbreak.equivalence' => $results,
        'outbreak.forkStates' => $decides,
        'outbreak.recheckTouchedKills' => $results,
        'outbreak.graph' => $decides,
        'outbreak.serve.enabled' => $judges,
        'outbreak.serve.snapshotEvery' => $judges,
        'outbreak.serve.syncEvery' => $judges,
        'outbreak.serve.debounce' => $judges,
        'outbreak.lines' => $decides,
        'outbreak.steps' => $results,
        'outbreak.stepFloor' => $results,
        'coverage.incremental' => $decides,
        'coverage.compressionLevel' => $judges,
        'paths[].glob' => $matching,
        'paths[].mutators.sets' => $matching,
        'paths[].mutators.except' => $matching,
        'paths[].timeouts.seconds' => $matching,
        'paths[].timeouts.most' => $matching,
        'paths[].staticCheck.tool' => $matching,
        'paths[].staticCheck.before' => $judges,
        'contexts' => $results,
    ]);
});

it('declares every key of the configuration reference, or the entries it lists', function (): void {
    $from = (string) strstr((string) file_get_contents(Tree::at('.docs/using/configuration.md')), '## Every key');
    $reference = (string) strstr($from, 'In a `composer.json`', before_needle: true);
    preg_match_all('/^\| `([a-zA-Z$.\[\]]+)`(?: \(`[a-z0-9]+`\))? \|/m', $reference, $keys);

    $declared = array_keys(Definition::effects());
    $undeclared = array_filter($keys[1], static fn(string $key): bool => ! array_any(
        $declared,
        static fn(string $setting): bool => $setting === $key || str_starts_with($setting, sprintf('%s[].', $key)),
    ));

    expect(array_values($undeclared))->toBe([]);
});

it('states the default budgets the configuration reference gives watch and pre-push, and the daemon\'s idle time and start', function (): void {
    $reference = (string) file_get_contents(Tree::at('.docs/using/configuration.md'));
    $default = static fn(string $key): string => preg_match(
        sprintf('/^\\| `%s` \\| [^|]+ \\| `([^`]+)` \\|/m', preg_quote($key, '/')),
        $reference,
        $row,
    ) === 1 ? $row[1] : sprintf('no row for %s', $key);

    expect([$default('local.watchBudget'), $default('local.prePushBudget')])
        ->toBe([Budgets::standard()->watch()->written(), Budgets::standard()->prePush()->written()])
        ->and([$default('local.serveIdle'), $default('local.serveStart'), $default('local.serveStartWait')])
        ->toBe([Local::none()->serve()->idle()->written(), Local::none()->serve()->start()->value, '10s'])
        ->and(Local::none()->serve()->startWait()->written())->toBe('10s')
        ->and(Local::of(serveStartWait: Seconds::of(3.0))->over(Local::none())->serve()->startWait()->written())->toBe('3s')
        ->and($default('local.inferSubsumed'))->toBe('true')
        ->and([Local::none()->inferSubsumed(), Local::of(inferSubsumed: false)->inferSubsumed()])->toBe([true, false])
        ->and(Local::of(inferSubsumed: false)->over(Local::none())->inferSubsumed())->toBeFalse()
        ->and(Local::none()->over(Local::of(inferSubsumed: false))->inferSubsumed())->toBeFalse();
});

it('gives runner.memory the default the configuration reference names', function (): void {
    $reference = (string) file_get_contents(Tree::at('.docs/using/configuration.md'));
    preg_match('/^\| `runner\.memory` \|.*\| `([^`]+)` \| \[0004\]/m', $reference, $row);

    expect($row[1] ?? null)->toBe(MemoryCap::standard()->written());
});

it('reads a config file that writes what a release retired as that release\'s file, naming the change and migrate', function (): void {
    $migrations = Migrations::of(Migration::in('2.0.0', Rename::of('runnr', 'runner')));
    $old = Json::parse('{"runnr": "pest"}');
    $current = Json::parse('{"runner": "pest"}');

    expect($old instanceof Json ? Definition::file($old, ProjectRoot::origin(), $migrations) : $old)
        ->toEqual(Invalid::because(Problem::at('runnr', '`runnr` became `runner` in 2.0.0: run `vendor/bin/mutation-gate migrate`')))
        ->and($current instanceof Json ? Definition::file($current, ProjectRoot::origin(), $migrations) : $current)
        ->toBeInstanceOf(Layer::class);
});
