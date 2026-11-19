<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Cli\Flow\LeftoverParts;
use NightWorksIO\MutationGate\Cli\Flow\Workspace;
use NightWorksIO\MutationGate\Core\Config\Shards;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMapFile;
use NightWorksIO\MutationGate\Core\File\Workspace as FileWorkspace;
use NightWorksIO\MutationGate\Core\Format\Kind;
use NightWorksIO\MutationGate\Core\Format\Lenient;
use NightWorksIO\MutationGate\Core\Format\Node;
use NightWorksIO\MutationGate\Core\Plan\LeftoverShare;
use NightWorksIO\MutationGate\Core\Plan\ShardId;
use NightWorksIO\MutationGate\Core\Proof\Companion;
use NightWorksIO\MutationGate\Core\Proof\LedgerFile;
use NightWorksIO\MutationGate\Tests\Support\Tree;
use NightWorksIO\MutationGate\Tests\Support\WorkflowFile;

// What the action, the reusable workflow and the release workflow promise a
// project that runs them (ADR-0011; ADR-0019), held
// to the YAML they ship.

/** The reusable workflow's path. */
const REUSABLE = '.github/workflows/mutation-gate.yml';

/** The release workflow's path. */
const RELEASE = '.github/workflows/release.yml';

/** The step of the action that restores PHPStan's result cache (ADR-0052). */
const ANALYSER_RESTORE = 'Restore the static analyser\'s result cache';

/** How the step that downloads an artifact again, after the first ran out of time or failed, is named. */
const RETRY = 'Retry downloading ';

/** How a step's `run` starts the gate from its own installation, which loads none of the project's code. */
const OWN_GATE = 'php "${GATE_ACTION}/bin/mutation-gate" ';

/**
 * Every step of a job, by its position.
 *
 * @return list<Node>
 */
function jobSteps(Node $job): array
{
    return Lenient::items($job->field('steps'));
}

/** Whether a step downloads an artifact the first time, not again. */
function downloadsFirst(Node $step): bool
{
    return str_starts_with(Lenient::text($step->field('uses')), 'actions/download-artifact@')
        && ! str_starts_with(Lenient::text($step->field('name')), RETRY);
}

/**
 * A mapping's values, as text, by their keys.
 *
 * @return array<array-key, string>
 */
function texts(Node $mapping): array
{
    return array_map(Lenient::text(...), Lenient::entries($mapping));
}

/** Whether a mapping names a secret in any of its values. */
function namesASecret(Node $mapping): bool
{
    return array_any(Lenient::entries($mapping), fn(Node $value): bool => str_contains(Lenient::text($value), 'secrets.'));
}

/** Whether a mapping hands on the job's token or a secret in any of its values. */
function holdsACredential(Node $mapping): bool
{
    return namesASecret($mapping)
        || array_any(Lenient::entries($mapping), fn(Node $value): bool => str_contains(Lenient::text($value), 'github.token'));
}

/** The variable Composer reads the credentials it installs with from. */
const INSTALL_CREDENTIALS = 'COMPOSER_AUTH';

/** Whether a step installs the project's dependencies, the one step a secret reaches in a job that runs its code. */
function installs(Node $step): bool
{
    return str_starts_with(Lenient::text($step->field('uses')), 'ramsey/composer-install@');
}

/** Whether a step's `run` starts the project's installed gate on a command that runs or loads the project's code. */
function runsTheProject(Node $step): bool
{
    return preg_match('/"\$\{GATE\}" (plan|run|survivors|verdict|config:show|pest:patch|infection:patch)\b/', Lenient::text($step->field('run'))) === 1;
}

/**
 * Every step of the action and of each job of the reusable workflow, named by where it stands.
 *
 * @return array<string, Node>
 */
function everyShippedStep(): array
{
    $steps = [];

    foreach (Lenient::items(WorkflowFile::at('action.yml')->field('runs')->field('steps')) as $at => $step) {
        $steps[sprintf('action.yml/%d %s', $at, Lenient::text($step->field('name')))] = $step;
    }

    foreach (Lenient::entries(WorkflowFile::at(REUSABLE)->field('jobs')) as $id => $job) {
        foreach (jobSteps($job) as $at => $step) {
            $steps[sprintf('%s/%d %s', $id, $at, Lenient::text($step->field('name')))] = $step;
        }
    }

    return $steps;
}

it('judges whatever the plan did, so a plan that cannot judge never leaves the protected check skipped', function (): void {
    $verdict = WorkflowFile::at(REUSABLE)->field('jobs')->field('verdict');
    $first = jobSteps($verdict)[0];

    expect(Lenient::text($verdict->field('if')))->toBe('${{ !cancelled() && needs.plan.result != \'skipped\' && needs.plan.outputs.waits != \'true\' }}')
        ->and(Lenient::text($first->field('if')))->toBe("needs.plan.result != 'success'")
        ->and(Lenient::text($first->field('run')))->toContain('echo "verdict=cannot-judge" >> "${GITHUB_OUTPUT}"')
        ->and(Lenient::text($first->field('run')))->toEndWith("exit 2\n")
        ->and(Lenient::text($verdict->field('outputs')->field('verdict')))
        ->toBe(sprintf('${{ steps.outputs.outputs.verdict || steps.%s.outputs.verdict }}', Lenient::text($first->field('id'))));
});

it('plans whatever the judge did, so a judge that fails makes the plan fail and never skips the protected check', function (): void {
    $plan = WorkflowFile::at(REUSABLE)->field('jobs')->field('plan');

    expect(Lenient::text($plan->field('if')))->not->toContain('needs.judge');
});

it('says why the judge refused where the verdict cannot judge, and passes no run that asked for a judge it lacks', function (): void {
    $verdict = WorkflowFile::at(REUSABLE)->field('jobs')->field('verdict');
    $first = jobSteps($verdict)[0];

    expect(Lenient::text(WorkflowFile::at(REUSABLE)->field('jobs')->field('judge')->field('outputs')->field('refused')))
        ->toBe('${{ steps.judge.outputs.refused }}')
        ->and(Lenient::text($first->field('env')->field('JUDGE_REFUSED')))->toBe('${{ needs.judge.outputs.refused }}')
        ->and(Lenient::text($first->field('run')))->toContain('The gate cannot judge this run: ${JUDGE_REFUSED}')
        ->and(Lenient::text($first->field('run')))->toEndWith("exit 2\n");
});

it('publishes nothing where the plan did not succeed, since there is then nothing to publish', function (): void {
    $publish = WorkflowFile::at(REUSABLE)->field('jobs')->field('publish');

    expect(Lenient::text($publish->field('if')))->toContain("!cancelled() && needs.plan.result == 'success' && ");
});

it('hands each secret only to the step that fetches or delivers, never to a whole job or the project\'s code', function (): void {
    $jobs = Lenient::entries(WorkflowFile::at(REUSABLE)->field('jobs'));
    $wholeJobs = [];
    $given = [];

    foreach ($jobs as $id => $job) {
        $wholeJobs[$id] = namesASecret($job->field('env'));

        foreach (jobSteps($job) as $step) {
            $run = Lenient::text($step->field('run'));
            $installs = installs($step);
            $given[] = [$id, Lenient::text($step->field('id')), str_starts_with($run, OWN_GATE), namesASecret($step->field('env')), $installs];
        }
    }

    $secretSteps = array_values(array_filter($given, static fn(array $step): bool => $step[3] && ! $step[4]));

    expect(array_filter($wholeJobs))->toBe([])
        ->and(array_map(static fn(array $step): array => [$step[0], $step[1], $step[2]], $secretSteps))
        ->toBe([['fetch', 'fetch', true], ['deliver', 'deliver', true]]);
});

it('hands the install credentials to the steps that install the project\'s dependencies, and nothing more', function (): void {
    $jobs = Lenient::entries(WorkflowFile::at(REUSABLE)->field('jobs'));
    $installing = [];

    foreach ($jobs as $id => $job) {
        foreach (jobSteps($job) as $step) {
            $installing = installs($step) ? [...$installing, [$id, Lenient::entries($step->field('env'))]] : $installing;
        }
    }

    $action = static fn(string $job): Node => jobSteps($jobs[$job])[WorkflowFile::stepsWhere($jobs[$job]->field('steps'), 'uses', static fn(string $uses): bool => str_starts_with($uses, './'))[0]];

    expect(array_column($installing, 0))->toBe(['plan', 'leftovers', 'survivors', 'survivors-report', 'verdict'])
        ->and(array_map(static fn(array $one): array => array_map(Lenient::text(...), $one[1]), $installing))
        ->each->toBe([INSTALL_CREDENTIALS => sprintf('${{ secrets.%s }}', INSTALL_CREDENTIALS)])
        ->and(Lenient::text($action('shard')->field('with')->field('composer-auth')))->toBe(sprintf('${{ secrets.%s }}', INSTALL_CREDENTIALS))
        ->and(Lenient::text($action('leftover')->field('with')->field('composer-auth')))->toBe(sprintf('${{ secrets.%s }}', INSTALL_CREDENTIALS));
});

it('alerts and traces from the deliver step alone', function (): void {
    $jobs = Lenient::entries(WorkflowFile::at(REUSABLE)->field('jobs'));
    $holding = [];

    foreach ($jobs as $id => $job) {
        foreach (jobSteps($job) as $step) {
            foreach (array_keys(Lenient::entries($step->field('env'))) as $name) {
                if (preg_match('/^(OTEL_|MUTATION_GATE_[A-Z]+_URL$|MUTATION_GATE_WEBHOOK_SECRET$)/', (string) $name) === 1) {
                    $holding[] = sprintf('%s/%s', $id, Lenient::text($step->field('id')));
                }
            }
        }
    }

    expect(array_values(array_unique($holding)))->toBe(['deliver/deliver']);
});

it('hands the verdict every coverage map the plan made, its own and each shard\'s, before it judges', function (): void {
    $steps = WorkflowFile::at(REUSABLE)->field('jobs')->field('verdict')->field('steps');
    $coverage = Workspace::coverage()->value();
    $named = 'mutation-gate-coverage-${{ needs.plan.outputs.attempt }}';
    $handed = array_keys(array_filter(
        Lenient::items($steps),
        static fn(Node $step): bool => downloadsFirst($step) && Lenient::text($step->field('with')->field('pattern')) === $named,
    ));
    $touching = WorkflowFile::stepsWhere($steps, 'run', static fn(string $run): bool => str_contains($run, $coverage));
    $judged = WorkflowFile::stepsWhere($steps, 'id', static fn(string $id): bool => $id === 'verdict');

    expect($handed)->toHaveCount(1)
        ->and(Lenient::text(Lenient::items($steps)[$handed[0]]->field('with')->field('path')))->toBe($coverage)
        ->and(dirname(Workspace::verdictCoverage()->value()))->toBe($coverage)
        ->and(dirname(Workspace::shardCoverage(ShardId::of(1))->value()))->toBe($coverage)
        ->and($touching)->toBe([])
        ->and($handed[0])->toBeLessThan($judged[0]);
});

it('downloads each artifact within two minutes, and once more with the same artifact and path where that ran out or failed', function (): void {
    $retried = [];

    foreach (Lenient::entries(WorkflowFile::at(REUSABLE)->field('jobs')) as $id => $job) {
        $steps = jobSteps($job);

        foreach ($steps as $at => $download) {
            if (! downloadsFirst($download)) {
                continue;
            }

            $retry = $steps[$at + 1];
            $results = str_starts_with(Lenient::text($download->field('with')->field('pattern')), 'mutation-gate-result-');
            $retried[] = sprintf('%s/%s', $id, Lenient::text($download->field('id')));

            expect(Lenient::text($download->field('timeout-minutes')))->toBe('${{ inputs.download-timeout }}')
                ->and(Lenient::boolean($download->field('continue-on-error'), otherwise: false))->toBeTrue()
                ->and(Lenient::text($retry->field('name')))->toStartWith(RETRY)
                ->and(Lenient::text($retry->field('if')))
                ->toBe(sprintf("steps.%s.outcome == 'failure'", Lenient::text($download->field('id'))))
                ->and(Lenient::text($retry->field('uses')))->toBe(Lenient::text($download->field('uses')))
                ->and(Lenient::text($retry->field('timeout-minutes')))->toBe('${{ inputs.download-timeout }}')
                ->and(Lenient::boolean($retry->field('continue-on-error'), otherwise: false))->toBe($results)
                ->and(texts($retry->field('with')))->toBe(texts($download->field('with')));
        }
    }

    $trigger = (string) file_get_contents(Tree::at('scripts/workflows/mutation-gate/trigger.yml'));
    $pattern = '/^      download-timeout:\n(?:        \S.*\n)*?        default: (?<minutes>\d+)$/mu';

    expect($retried)->toContain('plan/download-map')
        ->and(array_unique($retried))->toBe($retried)
        ->and(preg_match($pattern, $trigger, $found) === 1 ? (int) $found['minutes'] : 0)->toBe(2);
});

it('spends nothing on a plan that runs no unit: no shard, no survivors, and a verdict that reads no result and, where one stands, no map', function (): void {
    $jobs = WorkflowFile::at(REUSABLE)->field('jobs');
    $runsAShard = "needs.plan.outputs.shards != '[]'";
    $verdict = $jobs->field('verdict')->field('steps');
    $download = static fn(string $pattern): Node => array_values(array_filter(
        Lenient::items($verdict),
        static fn(Node $step): bool => Lenient::text($step->field('with')->field('pattern')) === $pattern,
    ))[0];
    $stale = Lenient::items($verdict)[WorkflowFile::stepsWhere($verdict, 'run', static fn(string $run): bool => str_ends_with(trim($run), 'gate_action.py" stale'))[0]];
    $action = WorkflowFile::at('action.yml')->field('runs')->field('steps');
    $survivors = Lenient::items($action)[WorkflowFile::stepsWhere(
        $action,
        'name',
        static fn(string $name): bool => $name === 'Re-check the last run\'s survivors',
    )[0]];

    expect(Lenient::text($jobs->field('plan')->field('outputs')->field('stands')))->toBe('${{ steps.plan.outputs.stands }}')
        ->and(Lenient::text($jobs->field('shard')->field('if')))->toContain($runsAShard)
        ->and(Lenient::text($jobs->field('survivors')->field('if')))->toEndWith(sprintf('&& %s }}', $runsAShard))
        ->and(Lenient::text($download('mutation-gate-result-${{ needs.plan.outputs.attempt }}-*')->field('if')))->toBe($runsAShard)
        ->and(Lenient::text($stale->field('if')))->toBe($runsAShard)
        ->and(Lenient::text($download('mutation-gate-coverage-${{ needs.plan.outputs.attempt }}')->field('if')))->toBe("needs.plan.outputs.stands != 'true'")
        ->and(Lenient::text($survivors->field('if')))->toEndWith("&& steps.plan.outputs.shards != '[]'");
});

it('hands each shard the plan\'s whole map beside its own, removing only the other shards\' directories', function (): void {
    $jobs = WorkflowFile::at(REUSABLE)->field('jobs');
    $coverage = Workspace::coverage()->value();
    $whole = CoverageMapFile::in(Workspace::coverage())->value();
    $shard = $jobs->field('shard')->field('steps');
    $touching = WorkflowFile::stepsWhere($shard, 'run', static fn(string $run): bool => str_contains($run, $coverage));
    $removing = Lenient::text(Lenient::items($shard)[$touching[0]]->field('run'));
    $plan = $jobs->field('plan')->field('steps');
    $uploads = WorkflowFile::stepsWhere($plan, 'uses', static fn(string $uses): bool => str_starts_with($uses, 'actions/upload-artifact@'));
    $named = 'mutation-gate-coverage-${{ github.run_attempt }}';
    $uploaded = array_values(array_filter(
        $uploads,
        static fn(int $at): bool => Lenient::text(Lenient::items($plan)[$at]->field('with')->field('name')) === $named,
    ));
    $paths = array_map(trim(...), explode("\n", trim(Lenient::text(Lenient::items($plan)[$uploaded[0]]->field('with')->field('path')))));
    $excluded = array_filter($paths, static fn(string $path): bool => str_starts_with($path, '!') && fnmatch(substr($path, 1), $whole));

    expect($touching)->toHaveCount(1)
        ->and(dirname($whole))->toBe($coverage)
        ->and($removing)->toContain(sprintf('find %s -mindepth 1 -maxdepth 1 -type d ! -name "shard-${SHARD}" ! -name opened', $coverage))
        ->and($paths)->toContain(sprintf('%s/', $coverage))
        ->and($excluded)->toBe([]);
});

/**
 * The first of these steps by position, past every step where there are none.
 *
 * @param list<int> $steps
 */
function firstStep(array $steps): int
{
    return $steps === [] ? PHP_INT_MAX : min($steps);
}

it('starts the services before any of the project\'s code and waits for every one in a clean shell that is told nothing of them, the job starting them under services-start: job', function (string $job): void {
    $node = WorkflowFile::at(REUSABLE)->field('jobs')->field($job);
    $steps = $node->field('steps');
    $action = WorkflowFile::at('action.yml')->field('runs')->field('steps');
    $clean = '/usr/bin/env -i PATH=/usr/bin:/bin /bin/bash --noprofile --norc -eo pipefail {0}';
    $start = WorkflowFile::stepsWhere($steps, 'run', static fn(string $run): bool => str_contains($run, 'services.sh" start'));
    $stop = WorkflowFile::stepsWhere($steps, 'run', static fn(string $run): bool => str_contains($run, 'services.sh" stop'));
    $code = WorkflowFile::stepsWhere($steps, 'uses', static fn(string $uses): bool => str_starts_with($uses, 'ramsey/composer-install@') || $uses === './.mutation-gate/workflow');
    $wait = WorkflowFile::stepsWhere($steps, 'run', static fn(string $run): bool => str_contains($run, 'services.sh" wait'));
    $prepare = WorkflowFile::stepsWhere($steps, 'name', static fn(string $name): bool => $name === 'Prepare what the tests need besides the dependencies');
    $gate = WorkflowFile::stepsWhere($steps, 'run', static fn(string $run): bool => str_contains($run, '"${GATE}"') || str_contains($run, '${GATE} '));
    $actionWait = WorkflowFile::stepsWhere($action, 'run', static fn(string $run): bool => str_contains($run, 'services.sh" wait'));
    $actionInstall = WorkflowFile::stepsWhere($action, 'uses', static fn(string $uses): bool => str_starts_with($uses, 'ramsey/composer-install@'));
    $actionPrepare = WorkflowFile::stepsWhere($action, 'name', static fn(string $name): bool => $name === 'Prepare what the tests need besides the dependencies');
    $runsTheAction = in_array($job, ['shard', 'leftover'], strict: true);
    [$waits, $waited, $before] = $runsTheAction
        ? [$action, $actionWait, firstStep($actionPrepare)]
        : [$steps, $wait, min(firstStep($prepare), firstStep($gate))];
    $told = static fn(Node $steps, int $at): Node => Lenient::items($steps)[$at];

    expect(Lenient::text($node->field('services')))->toBe("\${{ inputs.services-start == 'job' && fromJSON(inputs.services || '{}') || fromJSON('{}') }}")
        ->and($start)->toHaveCount(1)
        ->and($start[0])->toBeLessThan(firstStep($code))
        ->and(Lenient::text($told($steps, $start[0])->field('env')->field('SERVICES_START')))->toBe('${{ inputs.services-start }}')
        ->and($waited)->toHaveCount(1)
        ->and($waited[0])->toBeLessThan($before)
        ->and($runsTheAction ? $waited[0] : 0)->toBeGreaterThan($runsTheAction ? firstStep($actionInstall) : -1)
        ->and(Lenient::text($told($waits, $waited[0])->field('shell')))->toBe($clean)
        ->and($told($waits, $waited[0])->field('env')->kind())->toBe(Kind::Nothing)
        ->and($stop)->toHaveCount(1)
        ->and(Lenient::text($told($steps, $stop[0])->field('if')))->toStartWith('always()')
        ->and(Lenient::text($told($steps, $stop[0])->field('shell')))->toBe($clean)
        ->and($runsTheAction ? Lenient::text($told($steps, $code[0])->field('with')->field('wait-for-services')) : '')
        ->toBe($runsTheAction ? "\${{ inputs.services-start != 'job' }}" : '');
})->with(['plan', 'shard', 'leftover', 'survivors', 'survivors-report', 'verdict']);

it('checks the workflow out under .mutation-gate, which the gate leaves out of every change and key', function (): void {
    expect(Lenient::text(WorkflowFile::at(REUSABLE)->field('env')->field('GATE_ACTION')))->toStartWith('.mutation-gate/');
});

it('has fetch write the store\'s copy of a ledger where the gate reads it beside its own', function (): void {
    expect(Lenient::text(WorkflowFile::at(REUSABLE)->field('env')->field('FETCHED')))->toBe(FileWorkspace::fetched()->value());
});

it('restores no ledger for one shard, which reads none', function (): void {
    $steps = WorkflowFile::at('action.yml')->field('runs')->field('steps');
    $restores = array_values(array_diff(
        WorkflowFile::stepsWhere($steps, 'uses', static fn(string $uses): bool => str_starts_with($uses, 'actions/cache/restore@')),
        WorkflowFile::stepsWhere($steps, 'name', static fn(string $name): bool => $name === ANALYSER_RESTORE),
    ));

    expect($restores)->toHaveCount(2);

    foreach ($restores as $at) {
        expect(Lenient::text(Lenient::items($steps)[$at]->field('if')))->toStartWith("inputs.deliver != 'true' && inputs.shard == '' && ");
    }
});

it('publishes the commit it verified and judged, never the tag read again by name', function (): void {
    $publish = WorkflowFile::at(RELEASE)->field('jobs')->field('publish');
    $steps = jobSteps($publish);
    $runs = implode("\n", array_map(static fn(Node $step): string => Lenient::text($step->field('run')), $steps));

    expect(Lenient::text($steps[0]->field('with')->field('ref')))->toBe('${{ github.sha }}')
        ->and(Lenient::text($steps[1]->field('env')->field('COMMIT')))->toBe('${{ github.sha }}')
        ->and(Lenient::text($steps[1]->field('run')))->toContain('if [ "${tagged}" != "${COMMIT}" ]; then')
        ->and($runs)->not->toContain('git rev-parse HEAD');
});

it('never resets a release branch a dispatch finds, which may hold the maintainer\'s edits', function (): void {
    $draft = WorkflowFile::at(RELEASE)->field('jobs')->field('draft');
    $runs = implode("\n", array_map(static fn(Node $step): string => Lenient::text($step->field('run')), jobSteps($draft)));

    expect($runs)->not->toContain('force=true')
        ->and($runs)->toContain('exists, and may hold edits of its changelog section.');
});

it('hands no step that runs the project\'s code a token or a secret, in the action or the reusable workflow', function (): void {
    $running = array_filter(everyShippedStep(), runsTheProject(...));
    $holding = array_filter($running, static fn(Node $step): bool => holdsACredential($step->field('env')) || holdsACredential($step->field('with')));

    expect(count($running))->toBeGreaterThan(8)
        ->and(array_keys($holding))->toBe([]);
});

it('gives the action\'s token only to naming the default branch, reading what the pull requests merged passed and fetching the PHAR, before the project installs, and to deliver, in a job of its own', function (): void {
    $steps = Lenient::items(WorkflowFile::at('action.yml')->field('runs')->field('steps'));
    $holding = [];
    $installs = 0;

    foreach ($steps as $at => $step) {
        $installs = Lenient::text($step->field('name')) === "Install the project's dependencies" ? $at : $installs;
        $holding = holdsACredential($step->field('env')) ? [...$holding, $at] : $holding;
    }

    [$default, $records, $phar, $deliver] = $holding;
    $delivering = Lenient::text($steps[$deliver]->field('run'));

    expect($holding)->toHaveCount(4)
        ->and(Lenient::text($steps[$default]->field('id')))->toBe('default')
        ->and(Lenient::text($steps[$records]->field('name')))->toBe('Read what the pull requests merged passed')
        ->and($records)->toBeLessThan($installs)
        ->and(Lenient::text($steps[$phar]->field('id')))->toBe('phar')
        ->and($phar)->toBeLessThan($installs)
        ->and($default)->toBeLessThan($installs)
        ->and(Lenient::text($steps[$deliver]->field('if')))->toBe("inputs.deliver == 'true'")
        ->and($delivering)->toContain('php "${GITHUB_ACTION_PATH}/bin/mutation-gate" deliver --from=')
        ->and(Lenient::text($steps[$installs]->field('if')))->toBe("inputs.deliver != 'true'");
});

it('stops a shard by its target before its job is cancelled', function (): void {
    $shards = (string) file_get_contents(Tree::at('scripts/workflows/mutation-gate/shards.yml'));
    $trigger = (string) file_get_contents(Tree::at('scripts/workflows/mutation-gate/trigger.yml'));
    $pattern = '/^      shard-timeout:\n(?:        \S.*\n)*?        default: (?<minutes>\d+)$/mu';
    $minutes = preg_match($pattern, $trigger, $found) === 1 ? (int) $found['minutes'] : 0;

    expect($shards)->toContain("  shard:\n    name: shard \${{ matrix.shard.id }} (\${{ matrix.shard.label }})\n    needs: [fetch, plan, judge]\n")
        ->and($shards)->toContain('    timeout-minutes: ${{ inputs.shard-timeout }}')
        ->and(Shards::standard()->stop()->target()->seconds())->toBeLessThan($minutes * 60.0);
});

it('hands what the shards left at their deadline to a second wave, whose results the verdict reads beside theirs', function (): void {
    $jobs = WorkflowFile::at(REUSABLE)->field('jobs');
    $cutting = $jobs->field('leftovers');
    $wave = $jobs->field('leftover');
    $step = static fn(Node $job, string $field, Closure $picks): Node => jobSteps($job)[WorkflowFile::stepsWhere($job->field('steps'), $field, $picks)[0]];
    $cut = $step($cutting, 'id', static fn(string $id): bool => $id === 'cut');
    $uploads = static fn(Node $job): Node => $step($job, 'uses', static fn(string $uses): bool => str_starts_with($uses, 'actions/upload-artifact@'))->field('with');
    $runs = $step($wave, 'uses', static fn(string $uses): bool => $uses === './.mutation-gate/workflow')->field('with');
    $results = 'mutation-gate-result-${{ needs.plan.outputs.attempt }}-*';
    $share = LeftoverShare::of(ShardId::of(7), 3);
    $shareResult = str_replace(['7', '3'], ['${{ matrix.share.shard }}', '${{ matrix.share.share }}'], LeftoverParts::resultOf(Workspace::results(), $share)->value());
    $action = (string) file_get_contents(Tree::at('action.yml'));

    // ADR-0190
    expect(array_map(Lenient::text(...), Lenient::items($cutting->field('needs'))))->toContain('shard')
        ->and(Lenient::text($cut->field('run')))->toContain('leftovers --plan=.mutation-gate/plan.json --results=.mutation-gate/results')
        ->and(Lenient::text($cutting->field('outputs')->field('shares')))->toBe('${{ steps.cut.outputs.shares }}')
        ->and(Lenient::text($uploads($cutting)->field('path')))->toBe(LeftoverParts::file(Workspace::results())->value())
        ->and(fnmatch($results, Lenient::text($uploads($cutting)->field('name'))))->toBeTrue()
        ->and(array_map(Lenient::text(...), Lenient::items($wave->field('needs'))))->toContain('leftovers')
        ->and(Lenient::text($wave->field('strategy')->field('matrix')->field('share')))->toBe('${{ fromJSON(needs.leftovers.outputs.shares) }}')
        ->and(Lenient::text($wave->field('timeout-minutes')))->toBe('${{ inputs.shard-timeout }}')
        ->and([Lenient::text($runs->field('shard')), Lenient::text($runs->field('leftover'))])->toBe(['${{ matrix.share.shard }}', '${{ matrix.share.share }}'])
        ->and(Lenient::text($uploads($wave)->field('path')))->toBe($shareResult)
        ->and(fnmatch($results, Lenient::text($uploads($wave)->field('name'))))->toBeTrue()
        ->and(array_map(Lenient::text(...), Lenient::items($jobs->field('verdict')->field('needs'))))->toContain('leftovers', 'leftover')
        ->and($action)->toContain('[ -z "${LEFTOVER}" ] || share=(--leftover="${LEFTOVER}")')
        ->and($action)->toContain('        LEFTOVER: ${{ inputs.leftover }}');
});

it('installs the gate the action delivers with from its own lock alone, running none of its scripts or plugins', function (): void {
    $steps = WorkflowFile::at('action.yml')->field('runs')->field('steps');
    $installing = WorkflowFile::stepsWhere($steps, 'name', static fn(string $name): bool => $name === "Install the gate's own copy");
    $run = Lenient::text(Lenient::items($steps)[$installing[0]]->field('run'));
    $script = (string) file_get_contents(Tree::at('resources/action/install.sh'));

    expect($run)->toBe('bash "${GITHUB_ACTION_PATH}/resources/action/install.sh" "${GITHUB_ACTION_PATH}"')
        ->and($script)->toContain('if [ ! -f "${gate}/${lock}" ]; then')
        ->and($script)->toContain('COMPOSER="${manifest}" composer install --working-dir="${gate}" --no-dev --no-scripts --no-plugins');
});

it('restores PHPStan\'s result cache in every run but a delivery\'s and one handed the plan\'s, and keeps the one a run that restored left under its own digest', function (): void {
    $steps = WorkflowFile::at('action.yml')->field('runs')->field('steps');
    $named = static fn(string $wanted): Node => Lenient::items($steps)[WorkflowFile::stepsWhere(
        $steps,
        'name',
        static fn(string $name): bool => $name === $wanted,
    )[0]];
    $restore = $named(ANALYSER_RESTORE);
    $save = $named('Save the static analyser\'s result cache');
    $digest = "hashFiles('.mutation-gate/phpstan/resultCache.php')";

    expect(Lenient::text($restore->field('if')))->toBe(sprintf("inputs.deliver != 'true' && %s == ''", $digest))
        ->and(Lenient::text($restore->field('with')->field('path')))->toBe('.mutation-gate/phpstan/resultCache.php')
        ->and(Lenient::text($restore->field('with')->field('key')))->toEndWith('-${{ github.run_id }}')
        ->and(Lenient::text($save->field('with')->field('key')))->toEndWith(sprintf('-${{ %s }}', $digest))
        ->and(Lenient::text($save->field('if')))->toContain(sprintf("%s != ''", $digest))
        ->and(Lenient::text($save->field('if')))->toContain('steps.analysed.outputs.cache-matched-key')
        ->and(Lenient::text($save->field('if')))->toContain("steps.analysed.outcome == 'success'");
});

it('caches the ledger and the kept coverage map the verdict left, keyed by both, in the action and the reusable workflow', function (): void {
    $steps = WorkflowFile::at('action.yml')->field('runs')->field('steps');
    $saving = Lenient::items($steps)[array_values(array_diff(
        WorkflowFile::stepsWhere($steps, 'uses', static fn(string $uses): bool => str_starts_with($uses, 'actions/cache/save@')),
        WorkflowFile::stepsWhere($steps, 'name', static fn(string $name): bool => $name === 'Save the static analyser\'s result cache'),
    ))[0]];
    $keeping = Lenient::text(Lenient::items($steps)[WorkflowFile::stepsWhere(
        $steps,
        'name',
        static fn(string $name): bool => $name === 'Keep what the verdict left for this scope',
    )[0]]->field('run'));
    $both = sprintf(
        "hashFiles(format('{0}/%s', steps.resolve.outputs.own_dir), format('{0}/%s', steps.resolve.outputs.own_dir))",
        LedgerFile::NAME,
        Companion::Coverage->value,
    );
    $reusable = WorkflowFile::at(REUSABLE)->field('jobs');
    $kept = [];

    foreach (['verdict', 'deliver'] as $job) {
        $jobSteps = $reusable->field($job)->field('steps');

        foreach (WorkflowFile::stepsWhere($jobSteps, 'uses', static fn(string $uses): bool => str_starts_with($uses, './.mutation-gate/workflow/resources/action/keep')) as $at) {
            $kept[] = [$job, Lenient::text(Lenient::items($jobSteps)[$at]->field('with')->field('from'))];
        }
    }

    $composite = Lenient::items(WorkflowFile::at('resources/action/keep/action.yml')->field('runs')->field('steps'));

    expect(Lenient::text($saving->field('with')->field('key')))->toContain($both)
        ->and(Lenient::text($saving->field('if')))->toContain(sprintf('%s != \'\'', $both))
        ->and($keeping)->toContain(sprintf('for file in %s %s; do', LedgerFile::NAME, Companion::Coverage->value))
        ->and($kept)->toBe([['verdict', '${{ env.DELIVERY }}/verdict'], ['deliver', '${{ env.DELIVERY }}/verdict']])
        ->and(Lenient::text($composite[0]->field('run')))->toBe('python3 "${GITHUB_ACTION_PATH}/../gate_action.py" keep')
        ->and(Lenient::text($composite[1]->field('uses')))->toStartWith('actions/cache/save@')
        ->and(Lenient::text($composite[1]->field('with')->field('key')))->toBe('${{ steps.keep.outputs.key }}');
});

it('lets only fetch and deliver ask for an OIDC token, with Azure\'s and GCS\'s federation from the repository\'s variables', function (): void {
    $federation = ['AZURE_TENANT_ID', 'AZURE_CLIENT_ID', 'MUTATION_GATE_GCS_PROVIDER', 'MUTATION_GATE_GCS_SERVICE_ACCOUNT'];
    $asking = [];
    $federated = [];

    foreach (Lenient::entries(WorkflowFile::at(REUSABLE)->field('jobs')) as $id => $job) {
        $asking = Lenient::text($job->field('permissions')->field('id-token')) === 'write' ? [...$asking, $id] : $asking;

        foreach (jobSteps($job) as $step) {
            $env = Lenient::entries($step->field('env'));
            $named = array_intersect_key($env, array_flip($federation));
            $federated = $named === [] ? $federated : [
                ...$federated,
                [$id, array_map(Lenient::text(...), $named)],
            ];
            $requested = array_intersect(array_keys($env), ['ACTIONS_ID_TOKEN_REQUEST_URL', 'ACTIONS_ID_TOKEN_REQUEST_TOKEN']);
            expect($requested)->toBe([]);
        }
    }

    $fromVariables = array_combine($federation, array_map(static fn(string $name): string => sprintf('${{ vars.%s }}', $name), $federation));

    expect($asking)->toBe(['fetch', 'deliver'])
        ->and($federated)->toBe([['fetch', $fromVariables], ['deliver', $fromVariables]]);
});

it('writes, for init --single, a run job that hands the action no credential, and a deliver job that alone holds them', function (): void {
    $jobs = Lenient::entries(WorkflowFile::at('resources/ci/github/single.yml')->field('jobs'));
    $holding = [];

    foreach ($jobs as $id => $job) {
        foreach (jobSteps($job) as $step) {
            $credited = holdsACredential($step->field('env')) || holdsACredential($step->field('with'));
            $holding[] = [$id, Lenient::text($step->field('with')->field('deliver')), $credited];
        }

        expect(holdsACredential($job->field('env')))->toBeFalse();
    }

    expect($holding)->toBe([['mutation', '', false], ['mutation', '', false], ['deliver', 'true', true]])
        ->and(Lenient::text($jobs['mutation']->field('permissions')->field('pull-requests')))->toBe('')
        ->and(Lenient::text($jobs['deliver']->field('needs')))->toBe('mutation')
        ->and(Lenient::text($jobs['deliver']->field('permissions')->field('id-token')))->toBe('write');
});

it('runs every job that needs another by a status function of its own and a check of what it needs, so a skipped job skips none after it', function (): void {
    $bare = [];

    foreach (Lenient::entries(WorkflowFile::at(REUSABLE)->field('jobs')) as $id => $job) {
        $needs = $job->field('needs');
        $needed = $needs->isPresent() ? [...Lenient::items($needs), $needs] : [];
        $names = array_values(array_filter(array_map(Lenient::text(...), $needed), static fn(string $need): bool => $need !== ''));
        $if = Lenient::text($job->field('if'));
        $checked = array_any($names, static fn(string $need): bool => str_contains($if, sprintf('needs.%s.result', $need)));
        $bare = $names === [] || ((str_contains($if, '!cancelled()') || str_contains($if, 'always()')) && $checked)
            ? $bare
            : [...$bare, $id];
    }

    expect($bare)->toBe([]);
});

it('grants the reusable workflow, wherever this repository calls it, every permission its jobs ask for, or no job of it starts', function (string $workflow, string $id): void {
    $caller = WorkflowFile::at($workflow)->field('jobs')->field($id);
    $asked = [];

    foreach (Lenient::entries(WorkflowFile::at(REUSABLE)->field('jobs')) as $job) {
        foreach (Lenient::entries($job->field('permissions')) as $scope => $level) {
            $asked[$scope] = Lenient::text($level) === 'write' || ($asked[$scope] ?? '') === 'write' ? 'write' : 'read';
        }
    }

    $granted = array_map(Lenient::text(...), Lenient::entries($caller->field('permissions')));
    $enough = ['read' => ['read', 'write'], 'write' => ['write']];
    $short = array_filter(
        $asked,
        static fn(string $level, string $scope): bool => ! in_array($granted[$scope] ?? 'none', $enough[$level], strict: true),
        ARRAY_FILTER_USE_BOTH,
    );

    expect(Lenient::text($caller->field('uses')))->toStartWith(sprintf('./%s', REUSABLE))
        ->and($asked)->not->toBe([])
        ->and($short)->toBe([]);
})->with([
    'the self-gate' => ['.github/workflows/ci.yml', 'mutation'],
    'the release' => [RELEASE, 'gate'],
]);

it('builds the PHAR in a job that holds no secret and may write nothing, and signs it in one that runs no Composer', function (): void {
    $jobs = Lenient::entries(WorkflowFile::at(RELEASE)->field('jobs'));
    $build = $jobs['build'];
    $composing = [];

    foreach ($jobs as $id => $job) {
        foreach (jobSteps($job) as $step) {
            $composer = installs($step)
                || str_starts_with(Lenient::text($step->field('uses')), 'shivammathur/setup-php@')
                || preg_match('/\bcomposer\b/', Lenient::text($step->field('run'))) === 1;
            $composing = $composer ? [...$composing, $id] : $composing;
        }
    }

    $buildSteps = jobSteps($build);
    $granted = array_map(Lenient::text(...), Lenient::entries($build->field('permissions')));
    $holding = array_filter($buildSteps, static fn(Node $step): bool => namesASecret($step->field('env')) || namesASecret($step->field('with')));

    expect(array_values(array_unique($composing)))->toBe(['build'])
        ->and($granted)->toBe(['contents' => 'read'])
        ->and($build->field('environment')->isPresent())->toBeFalse()
        ->and($holding)->toBe([]);
});

it('builds a release only once its gate has passed, and nothing turns the gate off', function (): void {
    $jobs = WorkflowFile::at(RELEASE)->field('jobs');

    expect($jobs->field('gate')->field('if')->isPresent())->toBeFalse()
        ->and($jobs->field('build')->field('if')->isPresent())->toBeFalse()
        ->and(array_map(Lenient::text(...), Lenient::items($jobs->field('build')->field('needs'))))->toContain('gate')
        ->and(array_map(Lenient::text(...), Lenient::items($jobs->field('publish')->field('needs'))))->toContain('build');
});

it('hands a release\'s gate the key that reads the ledger, and none that writes it', function (): void {
    $secrets = array_map(strval(...), array_keys(Lenient::entries(WorkflowFile::at(RELEASE)->field('jobs')->field('gate')->field('secrets'))));

    expect($secrets)->toBe(['MUTATION_GATE_READ_AWS_ACCESS_KEY_ID', 'MUTATION_GATE_READ_AWS_SECRET_ACCESS_KEY']);
});

it('installs and builds a release under the version its tag names, and checks the PHAR says it', function (): void {
    $build = WorkflowFile::at(RELEASE)->field('jobs')->field('build');
    $checks = WorkflowFile::stepsWhere($build->field('steps'), 'name', static fn(string $name): bool => $name === 'Check the PHAR says the tag\'s version');

    expect(Lenient::text($build->field('env')->field('COMPOSER_ROOT_VERSION')))->toBe('${{ needs.verify.outputs.version }}')
        ->and($checks)->toHaveCount(1);
});

it('sets up the extensions on a release\'s gate that the package\'s own gate has', function (): void {
    $of = static fn(string $workflow, string $job): string => Lenient::text(WorkflowFile::at($workflow)->field('jobs')->field($job)->field('with')->field('extensions'));

    expect($of('.github/workflows/ci.yml', 'mutation'))->not->toBe('')
        ->and($of(RELEASE, 'gate'))->toBe($of('.github/workflows/ci.yml', 'mutation'));
});

it('signs, attests and pushes only the PHARs whose SHA-256s build named', function (string $id, string $using, string $checking, string $signing, array $digests): void {
    $steps = WorkflowFile::at(RELEASE)->field('jobs')->field($id)->field('steps');
    $checked = WorkflowFile::stepsWhere($steps, 'name', static fn(string $name): bool => $name === $checking);
    $used = [
        ...WorkflowFile::stepsWhere($steps, 'uses', static fn(string $uses): bool => str_starts_with($uses, $using)),
        ...WorkflowFile::stepsWhere($steps, 'run', static fn(string $run): bool => str_contains($run, $using)),
    ];
    $signed = WorkflowFile::stepsWhere($steps, 'name', static fn(string $name): bool => $name === $signing);
    $guarded = [...$used, ...$signed];
    $check = Lenient::items($steps)[$checked[0]];

    expect($checked)->toHaveCount(1)
        ->and($guarded)->not->toBe([])
        ->and($guarded)->each->toBeGreaterThan($checked[0]);

    /** @var array<string, array{string, string}> $digests */
    foreach ($digests as $variable => [$output, $phar]) {
        expect(Lenient::text($check->field('env')->field($variable)))->toBe(sprintf('${{ needs.build.outputs.%s }}', $output))
            ->and(Lenient::text($check->field('run')))->toContain(sprintf('echo "${%s}  %s" | sha256sum --check --strict', $variable, $phar));
    }
})->with([
    'the release' => [
        'publish',
        'actions/attest-build-provenance@',
        'Check the PHARs are the ones build made',
        'Sign the PHARs with the release key',
        ['DIGEST' => ['digest', 'build/mutation-gate.phar'], 'JUDGE_DIGEST' => ['judge-digest', 'build/mutation-gate-judge.phar']],
    ],
    'the image' => [
        'image-build',
        'docker buildx build ',
        'Check the PHAR is the one build made',
        'Sign the PHAR with the release key',
        ['DIGEST' => ['digest', 'build/mutation-gate.phar']],
    ],
]);

it('keeps each pull request\'s pass and reads it on the push that merged it by default, so reuse.identical finds it', function (): void {
    $reusable = WorkflowFile::at(REUSABLE)->field('on')->field('workflow_call')->field('inputs')->field('merged-records');
    $action = WorkflowFile::at('action.yml')->field('inputs')->field('merged-records');

    // ADR-0198
    expect($reusable->field('default')->boolean())->toBeTrue()
        ->and(Lenient::text($action->field('default')))->toBe('true')
        ->and(Lenient::text($reusable->field('description')))->toContain('reuse.identical')
        ->and(Lenient::text($action->field('description')))->toContain('reuse.identical')
        ->and(Lenient::text(WorkflowFile::at(REUSABLE)->field('jobs')->field('fetch')->field('permissions')->field('actions')))->toBe('read')
        ->and(Lenient::text(WorkflowFile::at(REUSABLE)->field('jobs')->field('fetch')->field('permissions')->field('pull-requests')))->toBe('read');
});
