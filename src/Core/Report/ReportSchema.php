<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Report;

use function array_map;
use function array_values;

use BackedEnum;

use function in_array;

use NightWorksIO\MutationGate\Core\Alert\AlertEvent;
use NightWorksIO\MutationGate\Core\Alert\WebhookPayload;
use NightWorksIO\MutationGate\Core\Cluster\ClusterId;
use NightWorksIO\MutationGate\Core\Cluster\ClusterKind;
use NightWorksIO\MutationGate\Core\Control\ControlEnd;
use NightWorksIO\MutationGate\Core\Control\ControlKind;
use NightWorksIO\MutationGate\Core\Cost\Step;
use NightWorksIO\MutationGate\Core\Format\JsonText;
use NightWorksIO\MutationGate\Core\Matrix\MatrixKind;
use NightWorksIO\MutationGate\Core\Matrix\Outcome;
use NightWorksIO\MutationGate\Core\Matrix\Standing;
use NightWorksIO\MutationGate\Core\Mutant\MergedParts;
use NightWorksIO\MutationGate\Core\Mutant\MutantRecord;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\RejectionRecord;
use NightWorksIO\MutationGate\Core\Runner\Uncovered;
use NightWorksIO\MutationGate\Core\Sample\Confidence;
use NightWorksIO\MutationGate\Core\Score\Percentage;
use NightWorksIO\MutationGate\Core\ThisPackage;
use NightWorksIO\MutationGate\Core\Verdict\BaselineState;
use NightWorksIO\MutationGate\Core\Verdict\Judgement;
use NightWorksIO\MutationGate\Core\Verdict\MutantJudgement;
use NightWorksIO\MutationGate\Core\Verdict\Origin;

use function sprintf;

/**
 * The JSON Schemas of the gate's own reports and of `explain`, built from the
 * same enums they are written from, and committed in `resources/`.
 *
 * @internal
 *
 * @phpstan-type Leaf array{
 *     type?: string,
 *     minimum?: int,
 *     maximum?: int,
 *     pattern?: string,
 *     const?: int|true,
 *     enum?: list<int|string>,
 * }
 * @phpstan-type Flat array{
 *     type: string,
 *     properties: array<string, Leaf>,
 *     required: list<string>,
 *     additionalProperties: bool,
 * }
 * @phpstan-type Listed array{type: string, items: Leaf}
 * @phpstan-type Rows array{type: string, items: Flat}
 * @phpstan-type Grouped array{
 *     type: string,
 *     properties: array<string, Leaf|Flat|Rows>,
 *     required: list<string>,
 *     additionalProperties: bool,
 * }
 * @phpstan-type Shallow array{
 *     type: string,
 *     properties: array<string, Leaf|Flat|Grouped|Listed>,
 *     required: list<string>,
 *     additionalProperties: bool,
 * }
 * @phpstan-type Nested array{type: string, items: Shallow}
 */
final readonly class ReportSchema
{
    /** The JSON Schema draft the gate's schemas are written in. */
    public const string DRAFT = 'http://json-schema.org/draft-07/schema#';

    /** A string, as a schema allows one. */
    public const array TEXT = ['type' => 'string'];

    /** A duration in seconds, as a schema allows one. */
    public const array SECONDS = ['type' => 'number', 'minimum' => 0];

    /** A score or a floor, as a schema allows one. */
    public const array PERCENT = ['type' => 'number', 'minimum' => 0, 'maximum' => Percentage::MOST];

    /** An instant in UTC, as every report writes one. */
    public const array INSTANT = ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}Z$'];

    /** A count, as a schema allows one. */
    public const array WHOLE = ['type' => 'integer', 'minimum' => 0];

    public const array LINE = ['type' => 'integer', 'minimum' => 1];

    public const array ID_SPELLING = ['type' => 'string', 'pattern' => '^[0-9a-f]{12}$'];

    private const string TESTS
        = 'The tests mutation says catch nothing, and those that can go without losing a kill (ADR-0014).';

    private const string EXPLAIN
        = 'One mutant, or a cluster of survivors and each of them, explained from what the gate keeps (ADR-0014).';

    private const array FLAG = ['type' => 'boolean'];

    /** A flag a report writes only where it holds, and then as `true`. */
    private const array PRESENT = ['const' => true];

    private const array TRACE_ID = ['type' => 'string', 'pattern' => '^[0-9a-f]{32}$'];

    private const array CLUSTER_ID = ['type' => 'string', 'pattern' => ClusterId::PATTERN];

    public static function json(): string
    {
        $timed = self::object(['start' => self::INSTANT, 'seconds' => self::SECONDS], []);
        $units = [];

        foreach (Origin::cases() as $origin) {
            $units[$origin->value] = self::WHOLE;
        }

        $run = self::object([
            'id' => self::TEXT,
            'traceId' => self::TRACE_ID,
            'phases' => self::object(['plan' => $timed, 'verdict' => $timed], ['plan', 'verdict']),
            'shards' => ['type' => 'array', 'items' => self::object([
                'shard' => self::LINE,
                'start' => self::INSTANT,
                'seconds' => self::SECONDS,
                'steps' => ['type' => 'array', 'items' => self::object([
                    'step' => self::oneOf(...Step::cases()),
                    'since' => self::SECONDS,
                    'seconds' => self::SECONDS,
                    'count' => self::WHOLE,
                    'controls' => ['type' => 'array', 'items' => self::object([
                        'kinds' => self::listOf(self::oneOf(...ControlKind::cases())),
                        'tests' => self::WHOLE,
                        'cases' => self::WHOLE,
                        'limit' => self::SECONDS,
                        'seconds' => self::SECONDS,
                        'end' => self::oneOf(...ControlEnd::cases()),
                    ], ['cases', 'seconds'])],
                ], ['count', 'controls'])],
            ], [])],
            'units' => self::object($units, []),
            'wallSeconds' => self::SECONDS,
            'runnerSeconds' => self::SECONDS,
            'measured' => self::FLAG,
        ], []);
        $money = self::object(['amount' => self::SECONDS, 'currency' => self::TEXT], []);
        $figure = self::object(
            [
                'wallSeconds' => self::SECONDS,
                'runnerSeconds' => self::SECONDS,
                'billedMinutes' => self::WHOLE,
                'price' => $money,
                'billedPrice' => $money,
            ],
            ['billedMinutes', 'price', 'billedPrice'],
        );

        return JsonText::encode([
            '$schema' => self::DRAFT,
            '$id' => sprintf(ThisPackage::SCHEMA, 'report'),
            'title' => 'mutation-gate report',
            'description' => 'Everything a mutation-gate verdict decided (ADR-0009).',
            ...self::object([
                'format' => ['const' => JsonReport::FORMAT],
                'judgement' => self::oneOf(Judgement::Passed, Judgement::Failed, Judgement::CannotJudge),
                'cutShort' => self::FLAG,
                'sample' => self::object([
                    'seed' => self::TEXT,
                    'confidence' => self::oneOf(...Confidence::cases()),
                    'margin' => self::PERCENT,
                ], []),
                'uncovered' => self::oneOf(...Uncovered::cases()),
                'score' => self::PERCENT,
                'counts' => self::counts(),
                'trees' => self::listOfObjects(self::tree()),
                'newCode' => self::listOfObjects(self::newCode()),
                'security' => self::listOfObjects(self::security()),
                'owners' => self::listOfObjects(self::owner()),
                'ownerFloors' => self::listOfObjects(self::ownerFloor()),
                'suites' => self::listOfObjects(self::object([
                    'name' => self::TEXT,
                    'covered' => self::WHOLE,
                    'killed' => self::WHOLE,
                    'score' => self::PERCENT,
                    'exact' => self::FLAG,
                    'said' => self::TEXT,
                ], ['score'])),
                'suitesUnscored' => self::TEXT,
                'suitesLowerBound' => self::TEXT,
                'matrix' => self::oneOf(...MatrixKind::cases()),
                'tests' => self::listOf(self::test([])),
                'mutants' => self::listOfObjects(self::mutant()),
                'clusters' => self::listOfObjects(self::cluster()),
                'reach' => self::listOf(self::TEXT),
                'warnings' => self::listOf(self::TEXT),
                'notes' => self::listOf(self::TEXT),
                'failures' => self::listOf(self::TEXT),
                'cannotJudge' => self::listOf(self::TEXT),
                'failingUnmutated' => self::listOfObjects(self::object([
                    'line' => self::TEXT,
                    'tests' => self::listOf(self::WHOLE),
                    'mutants' => self::listOf(self::ID_SPELLING),
                ], [])),
                'why' => self::listOf(self::TEXT),
                'next' => self::listOf(self::TEXT),
                'provenance' => self::provenance(),
                'run' => $run,
                'cost' => self::object([
                    'planned' => $figure,
                    'measured' => $figure,
                    'spared' => self::object(['seconds' => self::SECONDS, 'price' => $money], ['price']),
                    'setupEstimated' => self::FLAG,
                    'perRunnerMinute' => $money,
                ], ['perRunnerMinute']),
                'savings' => ['oneOf' => [
                    self::object([
                        'fullRun' => self::object(
                            ['seconds' => self::SECONDS, 'measuredPercent' => self::PERCENT],
                            [],
                        ),
                        'saved' => self::object(
                            ['reachSeconds' => self::SECONDS, 'proofsSeconds' => self::SECONDS],
                            [],
                        ),
                        'sharding' => self::object(
                            ['waitSavedSeconds' => self::SECONDS, 'setupSeconds' => self::SECONDS],
                            [],
                        ),
                    ], ['sharding']),
                    self::object(['noHistory' => self::PRESENT], []),
                ]],
                'pruning' => self::object([
                    'mutators' => self::listOfObjects(self::object([
                        'name' => self::TEXT,
                        'window' => self::WHOLE,
                        'lastSurvivor' => self::TEXT,
                    ], ['lastSurvivor'])),
                    'units' => self::WHOLE,
                    'carried' => self::WHOLE,
                    'auditSeconds' => self::SECONDS,
                    'savedSeconds' => self::SECONDS,
                ], []),
                'heatmap' => HeatmapSchema::report(),
                'costReport' => CostReportSchema::report(),
                'reused' => self::object([
                    'commit' => self::TEXT,
                    'from' => self::TEXT,
                    'inputs' => self::TEXT,
                    'run' => self::TEXT,
                ], ['run']),
            ], [
                'sample',
                'score',
                'suitesUnscored',
                'suitesLowerBound',
                'run',
                'cost',
                'savings',
                'pruning',
                'heatmap',
                'costReport',
                'reused',
            ]),
        ]);
    }

    /** The schema of the `tests` report: the tests mutation says are useless, and those that can go (ADR-0014). */
    public static function tests(): string
    {
        $row = self::object(['name' => self::TEXT, 'standing' => self::oneOf(...Standing::cases())], []);
        $test = self::object([
            'test' => self::TEXT,
            'standing' => self::oneOf(Standing::KillsNothing, Standing::NeverFirst),
            'covers' => self::WHOLE,
            'rows' => ['type' => 'array', 'items' => $row],
        ], ['rows']);
        $kill = self::object(['mutant' => self::ID_SPELLING, 'keptBy' => self::TEXT], []);
        $weak = self::object([
            'test' => self::TEXT,
            'assertions' => self::listOf(self::TEXT),
            'survivors' => self::listOf(self::ID_SPELLING),
            'assert' => self::TEXT,
        ], []);
        $removable = self::object([
            'test' => self::TEXT,
            'seconds' => self::SECONDS,
            'kills' => ['type' => 'array', 'items' => $kill],
        ], ['seconds']);

        return JsonText::encode([
            '$schema' => self::DRAFT,
            '$id' => sprintf(ThisPackage::SCHEMA, 'tests'),
            'title' => 'mutation-gate tests report',
            'description' => self::TESTS,
            ...self::object([
                'format' => ['const' => TestsReport::FORMAT],
                'matrix' => self::oneOf(...MatrixKind::cases()),
                'noCoverage' => self::TEXT,
                'useless' => ['type' => 'array', 'items' => $test],
                'notAssessed' => self::WHOLE,
                'redundant' => ['oneOf' => [
                    self::object(['needs' => self::TEXT], []),
                    self::object([
                        'kept' => self::listOf(self::TEXT),
                        'removable' => ['type' => 'array', 'items' => $removable],
                    ], []),
                ]],
                'weak' => ['type' => 'array', 'items' => $weak],
            ], ['noCoverage']),
        ]);
    }

    /** The schema of `explain --format=json`: a mutant, or a cluster and its members, explained (ADR-0014). */
    public static function explain(): string
    {
        $listed = self::listOf(self::TEXT);
        $record = self::object([
            'status' => self::oneOf(...MergedParts::statuses()),
            'run' => self::TEXT,
            'scope' => self::TEXT,
            'at' => self::INSTANT,
        ], []);
        $explained = self::object([
            'mutant' => self::mutant(),
            'judgingSeconds' => self::SECONDS,
            'tests' => self::listOf(self::test(['outcome' => self::oneOf(...Outcome::cases())])),
            'unit' => ['oneOf' => [
                self::unit(['run' => self::TEXT, 'reach' => $listed]),
                self::object(['unknown' => self::TEXT], []),
            ]],
            'history' => self::listOf($record),
        ], ['judgingSeconds']);

        return JsonText::encode([
            '$schema' => self::DRAFT,
            '$id' => sprintf(ThisPackage::SCHEMA, 'explain'),
            'title' => 'mutation-gate explain',
            'description' => self::EXPLAIN,
            ...self::object([
                'format' => ['const' => ExplanationJson::FORMAT],
                'cluster' => self::cluster(),
                'mutants' => ['type' => 'array', 'items' => $explained],
            ], ['cluster']),
        ]);
    }

    /** The schema of what the `webhook` reporter posts when the default branch changes state (ADR-0016). */
    public static function webhook(): string
    {
        $lowered = self::object(['from' => self::PERCENT, 'reason' => self::TEXT], ['reason']);
        $tree = self::object(
            [
                'path' => self::TEXT,
                'floor' => self::PERCENT,
                'score' => self::PERCENT,
                'previous' => self::PERCENT,
                'lowered' => $lowered,
            ],
            ['floor', 'score', 'previous', 'lowered'],
        );

        return JsonText::encode([
            '$schema' => self::DRAFT,
            '$id' => sprintf(ThisPackage::SCHEMA, 'webhook'),
            'title' => 'mutation-gate webhook',
            'description' => 'What the webhook reporter posts when the default branch changes state (ADR-0016).',
            ...self::object([
                'format' => ['const' => WebhookPayload::FORMAT],
                'event' => self::oneOf(...AlertEvent::cases()),
                'repository' => self::TEXT,
                'ref' => self::TEXT,
                'commit' => self::TEXT,
                'run' => self::TEXT,
                'verdict' => self::oneOf(Judgement::Passed, Judgement::Failed, Judgement::CannotJudge),
                'trees' => ['type' => 'array', 'items' => $tree],
                'cannotJudge' => self::listOf(self::TEXT),
            ], []),
        ]);
    }

    /** @return Shallow */
    private static function provenance(): array
    {
        $package = self::object(['package' => self::TEXT, 'version' => self::TEXT, 'reference' => self::TEXT], []);

        return self::object([
            'gate' => $package,
            'commit' => self::TEXT,
            'runner' => self::object(['name' => self::TEXT, 'packages' => self::rowsOf($package)], []),
            'wallSeconds' => self::SECONDS,
            'baseline' => self::object(
                ['file' => self::TEXT, 'state' => self::oneOf(...BaselineState::cases())],
                ['file'],
            ),
        ], ['gate', 'commit', 'runner', 'wallSeconds']);
    }

    /** @return Shallow */
    private static function tree(): array
    {
        return self::object([
            'path' => self::TEXT,
            'package' => self::TEXT,
            'declared' => self::PERCENT,
            'exempt' => self::TEXT,
            'baseline' => self::PERCENT,
            'floor' => self::PERCENT,
            'score' => self::PERCENT,
            'base' => self::PERCENT,
            'raised' => self::PERCENT,
            'estimate' => self::object([
                'score' => self::PERCENT,
                'lower' => self::PERCENT,
                'upper' => self::PERCENT,
                'confidence' => self::oneOf(...Confidence::cases()),
                'units' => self::object(
                    ['sampled' => self::WHOLE, 'exact' => self::WHOLE, 'total' => self::WHOLE],
                    [],
                ),
            ], ['score']),
            'judgement' => self::oneOf(...Judgement::cases()),
            'said' => self::TEXT,
            'counts' => self::counts(),
            'units' => self::listOf(self::unit([])),
            'mutants' => self::listOf(self::ID_SPELLING),
        ], ['declared', 'exempt', 'baseline', 'floor', 'score', 'base', 'raised', 'estimate']);
    }

    /** @return Shallow */
    private static function newCode(): array
    {
        return self::object([
            'package' => self::TEXT,
            'floor' => self::PERCENT,
            'score' => self::PERCENT,
            'judgement' => self::oneOf(Judgement::Passed, Judgement::Failed, Judgement::NothingToMutate),
            'said' => self::TEXT,
            'counts' => self::counts(),
            'mutants' => self::listOf(self::ID_SPELLING),
        ], ['score']);
    }

    /** @return Shallow */
    private static function security(): array
    {
        return self::object([
            'package' => self::TEXT,
            'declared' => self::PERCENT,
            'baseline' => self::PERCENT,
            'floor' => self::PERCENT,
            'score' => self::PERCENT,
            'raised' => self::PERCENT,
            'judgement' => self::oneOf(Judgement::Passed, Judgement::Failed, Judgement::NothingToMutate),
            'said' => self::TEXT,
            'counts' => self::counts(),
            'mutants' => self::listOf(self::ID_SPELLING),
        ], ['declared', 'baseline', 'floor', 'score', 'raised']);
    }

    /** @return Shallow */
    private static function owner(): array
    {
        return self::object([
            'owners' => self::listOf(self::TEXT),
            'score' => self::PERCENT,
            'judgement' => self::oneOf(Judgement::Passed, Judgement::NothingToMutate),
            'said' => self::TEXT,
            'counts' => self::counts(),
            'mutants' => self::listOf(self::ID_SPELLING),
        ], ['score']);
    }

    /** @return Shallow */
    private static function ownerFloor(): array
    {
        return self::object([
            'owner' => self::TEXT,
            'floor' => self::PERCENT,
            'score' => self::PERCENT,
            'judgement' => self::oneOf(Judgement::Passed, Judgement::Failed, Judgement::NothingToMutate),
            'said' => self::TEXT,
            'counts' => self::counts(),
            'mutants' => self::listOf(self::ID_SPELLING),
        ], ['score']);
    }

    /**
     * A mutant; a kill a ledger proved keeps no family or diff, so it leaves
     * both out.
     *
     * @return Shallow
     */
    private static function mutant(): array
    {
        return self::object([
            'id' => self::ID_SPELLING,
            'file' => self::TEXT,
            'line' => self::LINE,
            'end' => self::LINE,
            'mutator' => self::TEXT,
            'family' => self::oneOf(...MutatorFamily::cases()),
            'diff' => self::TEXT,
            'status' => self::oneOf(...MergedParts::statuses()),
            'judgement' => self::oneOf(...MutantJudgement::cases()),
            'reason' => self::TEXT,
            MutantRecord::REJECTION => self::object([
                RejectionRecord::ANALYSER => self::TEXT,
                RejectionRecord::FILE => self::TEXT,
                RejectionRecord::CODE => self::TEXT,
                RejectionRecord::MESSAGE => self::TEXT,
            ], []),
            'changedLine' => self::FLAG,
            'carriedPruned' => self::PRESENT,
            'coveredBy' => self::listOf(self::WHOLE),
            'judgedBy' => self::listOf(self::WHOLE),
            'killedBy' => self::listOf(self::WHOLE),
            'failingUnmutated' => self::listOf(self::WHOLE),
            'hint' => self::TEXT,
            'try' => self::TEXT,
            'reproduce' => self::TEXT,
            'explain' => self::TEXT,
            'seconds' => self::SECONDS,
            'limit' => self::SECONDS,
            'cluster' => self::CLUSTER_ID,
            'removable' => self::PRESENT,
        ], [
            'end',
            'family',
            'diff',
            'reason',
            MutantRecord::REJECTION,
            'carriedPruned',
            'judgedBy',
            'failingUnmutated',
            'try',
            'seconds',
            'limit',
            'cluster',
            'removable',
        ]);
    }

    /**
     * A test, as a report lists it once for its mutants to point at, with
     * any properties a report adds to it.
     *
     * @param  array<string, Leaf> $added
     * @return Flat
     */
    private static function test(array $added): array
    {
        return self::object([
            'id' => self::TEXT,
            'name' => self::TEXT,
            'file' => self::TEXT,
            'row' => self::TEXT,
            'seconds' => self::SECONDS,
            ...$added,
        ], ['file', 'row', 'seconds']);
    }

    /**
     * A unit of a tree and how the run took it, with any properties a report adds to it.
     *
     * @param  array<string, Leaf> $added
     * @return Shallow
     */
    private static function unit(array $added): array
    {
        return self::object([
            'path' => self::TEXT,
            'group' => self::TEXT,
            'filter' => self::TEXT,
            'origin' => self::oneOf(...Origin::cases()),
            ...$added,
        ], ['group', 'filter', 'run']);
    }

    /** @return Shallow */
    private static function cluster(): array
    {
        return self::object([
            'id' => self::CLUSTER_ID,
            'kind' => self::oneOf(...ClusterKind::cases()),
            'members' => self::listOf(self::ID_SPELLING),
            'representative' => self::ID_SPELLING,
        ], []);
    }

    /** @return Flat */
    private static function counts(): array
    {
        $numbers = [];

        foreach (MutantJudgement::cases() as $judgement) {
            $numbers[$judgement->value] = self::WHOLE;
        }

        return self::object($numbers, []);
    }

    /**
     * An object with exactly these properties, all required but the optional ones.
     *
     * @template P
     *
     * @param  array<string, P> $properties
     * @param  list<string>     $optional
     * @return array{type: string, properties: array<string, P>, required: list<string>, additionalProperties: bool}
     */
    private static function object(array $properties, array $optional): array
    {
        $required = [];

        foreach ($properties as $name => $property) {
            $required = in_array($name, $optional, strict: true) ? $required : [...$required, $name];
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => $required,
            'additionalProperties' => false,
        ];
    }

    /**
     * A list of values, or of objects with no object inside.
     *
     * @param  Leaf $items
     * @return Listed
     */
    private static function listOf(array $items): array
    {
        return ['type' => 'array', 'items' => $items];
    }

    /**
     * A list of objects.
     *
     * @param  Shallow $items
     * @return Nested
     */
    private static function listOfObjects(array $items): array
    {
        return ['type' => 'array', 'items' => $items];
    }

    /**
     * A list of objects with no object inside.
     *
     * @param  Flat $items
     * @return Rows
     */
    private static function rowsOf(array $items): array
    {
        return ['type' => 'array', 'items' => $items];
    }

    /** @return array{enum: list<int|string>} */
    private static function oneOf(BackedEnum ...$cases): array
    {
        return ['enum' => array_values(array_map(static fn(BackedEnum $case): int|string => $case->value, $cases))];
    }
}
