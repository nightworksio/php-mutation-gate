<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Config;

use function in_array;
use function sprintf;
use function str_starts_with;

/**
 * The classes a `mutation-gate.php` builds the gate with (ADR-0002): every
 * class of the builder's package, and the values of the core it names. None
 * of them reads a file, so a config that names only these reads none by
 * naming them.
 *
 * @internal
 */
final readonly class BuilderClasses
{
    /** The package whose builder classes a config's calls name. */
    public const string BUILDER = 'NightWorksIO\\MutationGate\\Config';

    /** The classes a config's calls name, in the order their `use` statements are written, each by its namespace. */
    public const array CLASSES = [
        'Badge' => self::BUILDER,
        'Baseline' => self::BUILDER,
        'Budget' => self::BUILDER,
        'CheckTiming' => self::BUILDER,
        'Ci' => self::BUILDER,
        'Comment' => self::BUILDER,
        'Context' => self::BUILDER,
        'Controls' => self::BUILDER,
        'CostModel' => self::BUILDER,
        'Costs' => self::BUILDER,
        'Coverage' => self::BUILDER,
        'Dashboard' => self::BUILDER,
        'Digest' => self::BUILDER,
        'EarlyStreams' => self::BUILDER,
        'Equivalence' => self::BUILDER,
        'Flaky' => self::BUILDER,
        'Floor' => self::BUILDER,
        'FreshRunSpeedUps' => self::BUILDER,
        'Gate' => self::BUILDER,
        'Heatmap' => self::BUILDER,
        'HeldUnits' => self::BUILDER,
        'Ignore' => self::BUILDER,
        'Ignores' => self::BUILDER,
        'LearnedTimeouts' => self::BUILDER,
        'Load' => self::BUILDER,
        'Local' => self::BUILDER,
        'LocalWork' => self::BUILDER,
        'Mutants' => self::BUILDER,
        'Mutators' => self::BUILDER,
        'NewCode' => self::BUILDER,
        'Option' => self::BUILDER,
        'Outbreak' => self::BUILDER,
        'OutbreakCache' => self::BUILDER,
        'OutbreakGraph' => self::BUILDER,
        'OutbreakServe' => self::BUILDER,
        'Outputs' => self::BUILDER,
        'Owner' => self::BUILDER,
        'Pace' => self::BUILDER,
        'PathRule' => self::BUILDER,
        'Pest' => self::BUILDER,
        'PestChildren' => self::BUILDER,
        'PestSpeedUps' => self::BUILDER,
        'PestWorkers' => self::BUILDER,
        'Pipeline' => self::BUILDER,
        'Plan' => self::BUILDER,
        'Preset' => self::BUILDER,
        'Processes' => self::BUILDER,
        'Proofs' => self::BUILDER,
        'Pruning' => self::BUILDER,
        'Reach' => self::BUILDER,
        'Report' => self::BUILDER,
        'Retention' => self::BUILDER,
        'Reuse' => self::BUILDER,
        'Runner' => self::BUILDER,
        'Sampling' => self::BUILDER,
        'SchemaSwitches' => self::BUILDER,
        'Shards' => self::BUILDER,
        'ShardShares' => self::BUILDER,
        'Source' => self::BUILDER,
        'SplitStream' => self::BUILDER,
        'StreamShards' => self::BUILDER,
        'StreamWork' => self::BUILDER,
        'Suggest' => self::BUILDER,
        'Survivors' => self::BUILDER,
        'StaticCheck' => self::BUILDER,
        'Tests' => self::BUILDER,
        'Timeouts' => self::BUILDER,
        'TimeoutSpeedUps' => self::BUILDER,
        'HeavyMutants' => self::BUILDER,
        'Timing' => self::BUILDER,
        'Tree' => self::BUILDER,
        'Uncovered' => self::BUILDER,
        'VersionControl' => self::BUILDER,
        'Glob' => 'NightWorksIO\\MutationGate\\Core\\File',
        'Cap' => 'NightWorksIO\\MutationGate\\Core\\Comment',
        'Detail' => 'NightWorksIO\\MutationGate\\Core\\Comment',
        'Lines' => 'NightWorksIO\\MutationGate\\Core\\Comment',
        'Mode' => 'NightWorksIO\\MutationGate\\Core\\Comment',
        'Occasion' => 'NightWorksIO\\MutationGate\\Core\\Comment',
        'Passing' => 'NightWorksIO\\MutationGate\\Core\\Comment',
        'Section' => 'NightWorksIO\\MutationGate\\Core\\Comment',
        'State' => 'NightWorksIO\\MutationGate\\Core\\Comment',
        'Toggle' => 'NightWorksIO\\MutationGate\\Core\\Comment',
        'LockMoveReach' => 'NightWorksIO\\MutationGate\\Core\\Config',
        'CpuProfile' => 'NightWorksIO\\MutationGate\\Core\\Local',
        'MacosClass' => 'NightWorksIO\\MutationGate\\Core\\Local',
        'OnBattery' => 'NightWorksIO\\MutationGate\\Core\\Local',
        'Priority' => 'NightWorksIO\\MutationGate\\Core\\Local',
        'WindowsClass' => 'NightWorksIO\\MutationGate\\Core\\Local',
        'WorkerShare' => 'NightWorksIO\\MutationGate\\Core\\Local',
        'MemoryCap' => 'NightWorksIO\\MutationGate\\Core\\Runner',
        'MemoryUnit' => 'NightWorksIO\\MutationGate\\Core\\Runner',
        'PathRuleMode' => 'NightWorksIO\\MutationGate\\Core\\Runner',
        'ServeStart' => 'NightWorksIO\\MutationGate\\Core\\Serve',
        'Withheld' => 'NightWorksIO\\MutationGate\\Core\\Runner',
        'Workers' => 'NightWorksIO\\MutationGate\\Core\\Runner',
    ];

    /** Whether a class, by its full name, is one a config builds the gate with. */
    public static function holds(string $class): bool
    {
        $named = [];

        foreach (self::CLASSES as $short => $namespace) {
            $named[] = sprintf('%s\\%s', $namespace, $short);
        }

        return str_starts_with($class, sprintf('%s\\', self::BUILDER)) || in_array($class, $named, strict: true);
    }
}
