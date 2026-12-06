<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Cli\Flow;

use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Change\Changes;
use NightWorksIO\MutationGate\Core\Config\Settings;
use NightWorksIO\MutationGate\Core\Cost\FirstRun;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\File\ByPath;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Order\RiskOrder;
use NightWorksIO\MutationGate\Core\Plan\Cut;
use NightWorksIO\MutationGate\Core\Plan\LeftToRun;
use NightWorksIO\MutationGate\Core\Plan\Shards;
use NightWorksIO\MutationGate\Core\Plan\Weighed;
use NightWorksIO\MutationGate\Core\Plan\Workload;
use NightWorksIO\MutationGate\Core\Proof\NewestProofs;
use NightWorksIO\MutationGate\Core\Reach\Packages;
use NightWorksIO\MutationGate\Core\Reach\Reach;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Tree\Tree;
use NightWorksIO\MutationGate\Core\Tree\Trees;
use NightWorksIO\MutationGate\Core\Unit\Units;
use NightWorksIO\MutationGate\Core\Verdict\MutantTriage;

use function sprintf;

/**
 * The shards a plan cuts the units it runs into: each of the project's root
 * package, since the runner runs the root package's suite, which does not
 * judge another package's code; each unit weighed by what the cost model
 * expects of it; each shard's units the riskiest first, the order a budget
 * runs them in.
 *
 * @internal
 */
final readonly class PlannedShards
{
    private const string PACKAGED = <<<'SAID'
        The package at %s has units to mutate, and the runner runs the suite of the project's root alone,
        which does not judge another package's code, so their mutants cannot be judged.
        SAID;


    public function __construct(private Adapters $adapters, private Settings $settings, private Setup $setup)
    {
    }

    /**
     * The units to run cut into shards, each of the project's root package,
     * where the runner has no ignore marker in them the config refuses, and
     * each shard's units the riskiest first, the order a budget runs them in,
     * and each expecting its runner to pay an opening run of a suite this long
     * first, where the runner opens each shard on the whole suite. A unit an
     * earlier run left a record of is weighed by its mutants left to run,
     * where the runner leaves the rest out (ADR-0343).
     */
    public function of(
        Units $toRun,
        Trees $trees,
        Ledgers $ledgers,
        FirstRun $firstRun,
        Cut $cut,
        Seconds $suite,
        RiskOrder $order,
        CoverageMap $map,
        LeftToRun $left,
    ): Shards|CannotJudge {
        $opening = $this->adapters->runner->behaviour()->opensEachShard() ? $suite : Seconds::none();
        $unmarked = new RunnerMarkers($this->adapters, $this->settings)->refusing($toRun);
        $shards = $unmarked instanceof Units
            ? $cut->opening($opening)
                ->cut($this->workload($unmarked, $trees, $ledgers, $firstRun, $left)->timedBy($map), $trees)
            : $unmarked;

        if (! $shards instanceof Shards) {
            return $shards;
        }

        $rooted = $this->rooted($shards, $order);

        return $rooted instanceof Shards ? $this->opened($rooted, $opening)->tailing($shards->tail()) : $rooted;
    }

    /**
     * The order a budget takes these units in, knowing when each of the least
     * risky last changed; by path among those where git cannot tell. A run
     * that knows no change, as a full one does not, reaches no unit by one.
     */
    public function riskOrder(Reached $reached, Trees $trees, NewestProofs $newest, Units $units): RiskOrder
    {
        $order = RiskOrder::of(
            $reached->changed() instanceof Changes ? $reached->reach() : Reach::nothing(Packages::of($trees)),
            $newest,
            MutantTriage::under($this->settings->triage()->timeouts(), $this->settings->triage()->headroom()),
        );
        $changed = $this->adapters->changes->lastChanged($order->least($units));

        return $changed instanceof ByPath ? $order->knowing($changed) : $order;
    }

    /** The shards, each expecting its runner to pay this opening run first. */
    private function opened(Shards $shards, Seconds $opening): Shards
    {
        $opened = [];

        foreach ($shards as $shard) {
            $part = $shard->testPart();
            $share = Seconds::of($opening->seconds() / $part->parts());
            $opened[] = $shard->estimated($shard->estimate()->opening($share));
        }

        return Shards::of(...$opened);
    }

    /** The shards, each in this order, where each is of the project's root package. */
    private function rooted(Shards $shards, RiskOrder $order): Shards|CannotJudge
    {
        $ordered = Shards::none();

        foreach ($shards as $shard) {
            $package = $shard->package()->path();

            if (! $package->equals(Path::root())) {
                return CannotJudge::because(sprintf(self::PACKAGED, $package->value()));
            }

            $ordered = $ordered->with($shard->ordered($order));
        }

        return $ordered;
    }

    /**
     * Each unit to run, in the package its tree is in, weighed by what the
     * cost model expects of it, or of its mutants left to run where the
     * runner leaves out those an earlier run judged.
     */
    private function workload(
        Units $units,
        Trees $trees,
        Ledgers $ledgers,
        FirstRun $firstRun,
        LeftToRun $left,
    ): Workload {
        $costs = $ledgers->costs($this->setup->gate);
        $left = $this->adapters->runner->behaviour()->opening()->leavesOutJudged() ? $left : LeftToRun::whole();
        $weighed = [];

        foreach ($units as $unit) {
            $tree = $trees->holding($unit->path());

            if ($tree instanceof Tree) {
                $estimated = $costs->estimated($this->adapters->costs, $unit, $firstRun);
                $weighed[] = $left->weighing(Weighed::of($unit, $tree->package(), $estimated));
            }
        }

        return Workload::of(...$weighed);
    }
}
