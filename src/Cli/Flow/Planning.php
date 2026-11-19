<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Cli\Flow;

use function count;

use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\Config\Settings;
use NightWorksIO\MutationGate\Core\Cost\FirstRun;
use NightWorksIO\MutationGate\Core\Cost\MutantSites;
use NightWorksIO\MutationGate\Core\Cost\PlanLaps;
use NightWorksIO\MutationGate\Core\Cost\PlanStep;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\Coverage\EntryKeys;
use NightWorksIO\MutationGate\Core\Coverage\MeasuredAt;
use NightWorksIO\MutationGate\Core\Coverage\Unplaced;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\Local\LocalSwitch;
use NightWorksIO\MutationGate\Core\Matrix\MatrixKind;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Order\KillHistory;
use NightWorksIO\MutationGate\Core\Order\Saved;
use NightWorksIO\MutationGate\Core\OwnArchive;
use NightWorksIO\MutationGate\Core\Plan\Briefing;
use NightWorksIO\MutationGate\Core\Plan\Considered;
use NightWorksIO\MutationGate\Core\Plan\Cut;
use NightWorksIO\MutationGate\Core\Plan\OwnOnly;
use NightWorksIO\MutationGate\Core\Plan\Plan;
use NightWorksIO\MutationGate\Core\Plan\Shards;
use NightWorksIO\MutationGate\Core\Proof\Digests;
use NightWorksIO\MutationGate\Core\Proof\Keys;
use NightWorksIO\MutationGate\Core\Proof\TakenProofs;
use NightWorksIO\MutationGate\Core\Proof\Writing;
use NightWorksIO\MutationGate\Core\Runner\CoverageRead;
use NightWorksIO\MutationGate\Core\Runner\CoverageRun;
use NightWorksIO\MutationGate\Core\Sample\Sample;
use NightWorksIO\MutationGate\Core\Subsumption\Subsumption;
use NightWorksIO\MutationGate\Core\Unit\Units;
use NightWorksIO\MutationGate\Core\Verdict\UnitResults;

use function sprintf;

/**
 * `plan`: the units of the trees, what the change reaches, each considered
 * unit's key, and the shards the units no proof covers are cut into; or a
 * plan that runs nothing, where a passed verdict whose inputs are identical
 * stands (ADR-0198). Every plan says the digest of the run's inputs. A shard
 * of a package other than the project's root cannot be planned: the runner
 * runs the root package's suite, which does not judge another package's code.
 *
 * @internal
 */
final readonly class Planning
{
    private const string WAITS = <<<'SAID'
        The run cannot start without a fresh coverage map, and the plan was asked to plan early alone,
        so it plans nothing: the caller that hands a fresh map runs it (ADR-0135).
        SAID;

    private const string REFUSED = <<<'SAID'
        The map the default branch keeps cannot plan the run early:
        %s
        The plan was asked to plan early alone, so it plans nothing:
        the caller that hands a fresh map runs it (ADR-0320).
        SAID;

    private const string NOT_FULL = <<<'SAID'
        A full kill matrix needs Infection to keep running after a failure, which it cannot.
        SAID;

    private PlanStopwatch $stopwatch;

    public function __construct(
        private Adapters $adapters,
        private Settings $settings,
        private Setup $setup,
        private bool $selectionOnly = false,
        PlanStopwatch|NotGiven $stopwatch = new NotGiven(),
    ) {
        $this->stopwatch = PlanStopwatch::given($stopwatch, $setup->clock);
    }

    /** Every step the plan ended, in the order they began (ADR-0220). */
    public function laps(): PlanLaps
    {
        return $this->stopwatch->laps();
    }

    /**
     * The plan of a run that records this much of the kill matrix, and how
     * its coverage map was measured, against the map its own scope or the
     * default branch keeps or, for `watch`, against the one its last round
     * left, which a quick round takes the changed files' coverage from
     * (ADR-0146); or why there is no plan.
     */
    public function plan(
        Mode $mode,
        CoverageRun|CoverageRead $coverage,
        Cut $cut,
        MatrixKind $matrix,
        bool $ownMap = false,
        bool $earlyOnly = false,
        QuickRound|NotGiven $quick = new NotGiven(),
    ): PlanMade|CannotJudge {
        $inventory = $this->adapters->runner->behaviour()->records($matrix)
            ? Inventory::forKeys($this->adapters, $this->settings)
            : CannotJudge::because(self::NOT_FULL);
        $this->stopwatch->lap(PlanStep::Inventory);

        if ($inventory instanceof CannotJudge) {
            return $inventory;
        }

        $writing = Writing::from($this->settings->proofs()->write()->value);
        $ledgers = Ledgers::read(
            $this->adapters->proofs,
            $inventory->standing,
            $writing,
            $mode->takes($this->settings->proofs()->taken()),
        );
        $this->stopwatch->lap(PlanStep::Ledgers);
        $reads = Keying::readsOf(
            $this->adapters,
            $this->settings,
            $this->setup,
            LearnedLimits::of($this->settings, $ledgers)->multiple(),
        );
        $identical = new IdenticalPlan($this->adapters, $this->settings, $this->setup);
        $inputs = $identical->inputs($inventory, $reads);
        $standing = $identical->standing($inventory, $ledgers, $mode, $matrix, $inputs);
        $this->stopwatch->lap(PlanStep::Unchanged);

        if ($standing instanceof PlanMade) {
            return $standing;
        }

        $early = new EarlyStart($this->adapters, $this->settings, $this->setup)
            ->keptMap($inventory, $ledgers, $mode, $coverage);
        $this->stopwatch->lap(PlanStep::Early);
        $planned = $early instanceof CoverageMeasured
            ? $this->plannedEarly($inventory, $writing, $mode, $early, $cut, $matrix, $ownMap, $quick)
            : $early;

        $made = match (true) {
            $planned instanceof PlanMade => $planned,
            $earlyOnly => $this->waiting($inventory, $planned),
            default => $this->measured($inventory, $ledgers, $mode, $coverage, $cut, $matrix, $ownMap, $quick),
        };

        return IdenticalPlan::briefed($made, $inputs);
    }

    /**
     * The plan of a run that waits for a fresh map, planning nothing, saying
     * why the kept map could not plan it where it was tried: the caller that
     * hands one runs it.
     */
    private function waiting(Inventory $inventory, CannotJudge|NotGiven $refused): PlanMade
    {
        $waits = Plan::of($inventory->standing->head(), Digest::ofNothing(), Keys::none(), Shards::none());
        $said = $refused instanceof CannotJudge ? sprintf(self::REFUSED, $refused->why()) : self::WAITS;

        return PlanMade::of($waits->briefed(Briefing::standard()->waitingForAMap()), $said);
    }

    /**
     * The plan of a run started early against the map it keeps, taking no
     * proof, since what it runs is judged again once the fresh map is in; or
     * why the kept map cannot plan it, where the run takes the path it takes
     * with no map kept (ADR-0320).
     */
    private function plannedEarly(
        Inventory $inventory,
        Writing $writing,
        Mode $mode,
        CoverageMeasured $early,
        Cut $cut,
        MatrixKind $matrix,
        bool $ownMap,
        QuickRound|NotGiven $quick,
    ): PlanMade|CannotJudge {
        $none = Ledgers::read($this->adapters->proofs, $inventory->standing, $writing, TakenProofs::None);
        $taking = $mode->takingNone();
        $made = $this->measured($inventory, $none, $taking, $early->request(), $cut, $matrix, $ownMap, $quick);

        return $made instanceof PlanMade ? $made->plannedEarly($early) : $made;
    }

    /**
     * The plan of a run whose coverage map is measured, or read, against the
     * map its own scope or the default branch keeps; or why there is none.
     */
    private function measured(
        Inventory $inventory,
        Ledgers $ledgers,
        Mode $mode,
        CoverageRun|CoverageRead $coverage,
        Cut $cut,
        MatrixKind $matrix,
        bool $ownMap,
        QuickRound|NotGiven $quick,
    ): PlanMade|CannotJudge {
        $warming = new PlannedWarmUp($this->adapters, $this->settings, $this->setup->clock)
            ->beforeCutting($coverage, $quick);

        return WarmingUp::settled(
            $warming,
            $this->measuredWith($inventory, $ledgers, $mode, $coverage, $cut, $matrix, $ownMap, $quick, $warming),
        );
    }

    /**
     * The plan of {@see measured()}, with the analyser's warm-up the plan
     * began where it reads its map and runs no test before it cuts its
     * shards (ADR-0180).
     */
    private function measuredWith(
        Inventory $inventory,
        Ledgers $ledgers,
        Mode $mode,
        CoverageRun|CoverageRead $coverage,
        Cut $cut,
        MatrixKind $matrix,
        bool $ownMap,
        QuickRound|NotGiven $quick,
        WarmingUp|NotGiven $warming,
    ): PlanMade|CannotJudge {
        $suites = SuiteCoverage::of($this->adapters, $inventory, $this->settings->proofs()->coverageCompressionLevel());
        $this->stopwatch->lap(PlanStep::Suites);
        $kept = new KeptCoverage($this->adapters, $this->settings, $this->setup);
        $names = new NameGraph($this->adapters)->named($inventory->suite);
        $this->stopwatch->lap(PlanStep::NameGraph);
        $entries = $kept->entries($inventory, $names);
        $this->stopwatch->lap(PlanStep::Entries);
        $measured = $kept->forRun($inventory, $entries, $coverage, $ownMap, $suites, $quick);
        $this->stopwatch->lap(PlanStep::Coverage);
        $request = $measured->request();
        $map = $kept->mapOf($measured, $suites);
        $this->stopwatch->lap(PlanStep::Map);

        $peak = $coverage instanceof CoverageRun ? $this->setup->memory->peak() : NotGiven::value();
        $cap = new CoverageCap($this->adapters, $this->settings);
        $map = $map instanceof CoverageMap ? $cap->holding($map, $peak) : $map;
        $this->stopwatch->lap(PlanStep::Cap);

        if ($map instanceof CannotJudge) {
            return $map;
        }

        $judges = MapJudges::of($this->adapters->runner, $map);
        $learned = LearnedLimits::of(
            $this->settings,
            $ledgers,
            $this->adapters->runner->identity($this->adapters->withheld),
        );
        $keying = Keying::of(
            $this->adapters,
            $this->settings,
            $this->setup,
            $inventory->suite,
            $judges,
            $names,
            $learned->multiple(),
        );
        $this->stopwatch->lap(PlanStep::Keying);
        $at = Measuring::of($this->adapters, $request);
        $saved = $quick instanceof QuickRound ? $quick->saved($entries, $judges->map()) : Saved::none();

        if ($saved instanceof CannotJudge) {
            return $saved;
        }

        $planned = $keying instanceof Keying
            ? $this->planned(
                $inventory,
                $ledgers,
                CoverageEntries::keysOver($entries, $map),
                $judges,
                $at,
                $keying,
                $mode,
                $learned->tailing($learned->cut($cut), ShardDeadline::limitOf($this->adapters->environment)),
                $matrix,
                $saved,
                $quick instanceof QuickRound,
                $warming,
            )
            : $keying;

        $briefing = $measured->briefing(Briefing::standard()->weighing($peak)->recording($matrix));

        return $planned instanceof Plan
            ? PlanMade::of(
                $planned->briefed($learned->briefing(
                    $this->adapters->briefing($briefing->standingAs($planned->briefing())),
                    $planned->shards()->tail(),
                )),
                $measured->said(),
            )->without($ledgers->unread())->learning(
                ...$learned->lines(),
                ...new CachedPacks($this->adapters, $this->settings)->lines($planned, $ledgers),
                ...JudgedRun::of($this->adapters->project, OwnArchive::running())
                    ->lines($this->settings->reach()->everything()),
            )
            : $planned;
    }

    private function planned(
        Inventory $inventory,
        Ledgers $ledgers,
        EntryKeys|NotGiven $entryKeys,
        MapJudges $judges,
        MeasuredAt|Unplaced $at,
        Keying $keying,
        Mode $mode,
        Cut $cut,
        MatrixKind $matrix,
        Saved $saved,
        bool $quick,
        WarmingUp|NotGiven $warming,
    ): Plan|CannotJudge {
        $map = $judges->map();
        $kind = $this->adapters->briefing(Briefing::standard()->recording($matrix))->profile();
        $base = $mode->changeBase(
            $ledgers,
            $inventory->standing,
            $kind,
            $this->settings->ci()->check(),
            $this->settings->reach()->defaultBranchSince(),
        );
        $reached = $base instanceof ChangeBase
            ? Reached::since(
                $base,
                $inventory->trees,
                $this->adapters,
                $this->settings,
                $inventory->suite,
                $judges,
                $this->setup->config,
            )
            : Reached::everything($inventory->trees, $base);
        $this->stopwatch->lap(PlanStep::Reach);
        $ownOnly = $reached->ownOnly();
        $now = $keying->digestsOf($inventory->units);
        $this->stopwatch->lap(PlanStep::Digests);
        $considering = $ledgers->considering(
            $inventory->units,
            $reached->reach(),
            $kind,
            OwnOnly::of($ownOnly, $now),
            $now,
        );
        $considering = $quick && $this->settings->local()->work()->isOn(LocalSwitch::ChangeOnly)
            ? $considering->reachedBy($reached->reach())
            : $considering;
        $carried = $this->unitsOf($considering->carried());
        $carriedOwn = $carried->within($ownOnly);
        $this->stopwatch->lap(PlanStep::Considering);
        $keys = $keying->keysOf($considering->considered());
        $this->stopwatch->lap(PlanStep::Keys);
        $cache = new CachedPacks($this->adapters, $this->settings);
        $cache->pulled($inventory->standing, $keying->base());
        $this->stopwatch->lap(PlanStep::Packs);
        $taken = $mode->takes($this->settings->proofs()->taken());
        $served = ServedProofs::read($this->adapters, $taken, $ledgers, $keys);
        $proving = $ledgers->caching($cache->read($inventory->standing, $keying->base())->serving($served))
            ->proving($considering->considered(), $keys, $keying->base(), $kind);
        $this->stopwatch->lap(PlanStep::Proving);
        $changed = new NewCode($this->adapters)->of($inventory->standing, $reached);
        $this->stopwatch->lap(PlanStep::NewCode);
        $auto = AutoSampling::of(
            $this->adapters,
            $this->settings,
            $this->setup,
            $mode,
            $inventory,
            $ledgers,
            $proving->toRun(),
            $changed,
            $ledgers->newest($kind),
        );
        $sample = new Sampled($this->adapters, $this->settings, $this->setup)
            ->drawn($auto->mode(), $inventory, $proving->toRun(), $reached, $changed, $ledgers->newest($kind), $base);
        $toRun = $sample instanceof Sample ? $sample->running($proving->toRun()) : $proving->toRun();
        $this->stopwatch->lap(PlanStep::Sampling);
        $pruned = new PrunedUnits($this->adapters, $this->settings, $this->setup)
            ->of($base, $ledgers, $ledgers->newest($kind), $toRun, $keying);
        $this->stopwatch->lap(PlanStep::Pruning);
        $reasons = KeysApart::said(
            OwnScopeStanding::said(
                $reached->reach()->reasons(),
                $proving->ownScopeProofs() + $considering->ownScopeProofs(),
            ),
            $proving->toRun(),
            $ledgers->defaultBranch(),
            $kind,
            $now,
            $ledgers->readsOwnScope(),
            $this->settings->effective()->output()->reports()->suggest()->enabled(),
        );
        $selection = Selection::of(
            $toRun,
            Considered::everything()
                ->proving($this->unitsOf($proving->proved()))
                ->carrying($carried)
                ->carryingOwn($carriedOwn)
                ->pruning($pruned),
            $changed,
            $auto->said($reasons),
            $map,
            $sample,
        );

        if ($this->selectionOnly) {
            return $selection->alone($inventory->standing, $keying->base(), $keys);
        }

        $opening = $map->durations()->total();
        $firstRun = $this->firstRun(
            $quick,
            $map,
            $ledgers->costs($this->setup->gate)->untimed($toRun),
            $toRun,
        );
        $this->stopwatch->lap(PlanStep::FirstRun);
        $planned = new PlannedShards($this->adapters, $this->settings, $this->setup);
        $shards = $planned->of(
            $toRun,
            $inventory->trees,
            $ledgers,
            $firstRun,
            $cut,
            $opening,
            $planned->riskOrder($reached, $inventory->trees, $ledgers->newest($kind), $toRun)->saving($saved),
            $map,
        );
        $this->stopwatch->lap(PlanStep::Cutting);
        $digests = $this->committed($now, $inventory->standing->head());
        $standing = new NothingReached($this->adapters, $this->settings, $this->setup)->briefing(
            $shards,
            $inventory,
            $ledgers,
            $base,
            $kind,
            $proving->ownScopeProofs() + $considering->ownScopeProofs(),
            count($proving->proved()),
        );
        $this->stopwatch->lap(PlanStep::Briefing);

        $considered = $selection->considered();

        return match (true) {
            $shards instanceof CannotJudge => $shards,
            $considered instanceof CannotJudge => $considered,
            default => $this->handed(
                $entryKeys,
                Plan::of($inventory->standing->head(), $keying->base(), $keys, $shards)
                    ->on($inventory->standing->runOn())
                    ->briefed($this->heldBriefed($standing, $shards, $map))
                    ->digesting($digests)
                    ->considering($considered)
                    ->naming($this->adapters->runner->names($map->tests(), $this->adapters->withheld)),
                $map,
                $at,
                $ledgers->killers(),
                new Inferring($this->adapters, $this->settings)->holding($ledgers),
                $warming,
            ),
        };
    }

    /**
     * The run's digests, taken at the commit the checkout is at where the
     * working tree holds nothing that commit does not, as read once every key
     * is built: a change made while they were built and still on disk then
     * reads as a change. One undone before then leaves the files as the
     * commit holds them, and a digest taken of it meanwhile matches neither,
     * so the result that records it never counts. A commit made while the
     * plan was made moves HEAD, and the digests then stand for no commit.
     */
    private function committed(Digests $digests, Revision $head): Digests
    {
        $clean = $this->adapters->repository->isClean() === true;
        $still = $this->adapters->repository->head();

        return $clean && $still instanceof Revision && $still->name() === $head->name()
            ? $digests->takenAt($head)
            : $digests;
    }

    /**
     * The plan, once everything it readies for every shard is ready (see
     * ShardHandoff). The whole map is where a later local command, such as
     * `pre-commit`, reads it without running the suite.
     */
    private function handed(
        EntryKeys|NotGiven $keys,
        Plan $plan,
        CoverageMap $map,
        MeasuredAt|Unplaced $at,
        KillHistory $history,
        Subsumption|NotGiven $held,
        WarmingUp|NotGiven $warming,
    ): Plan|CannotJudge {
        $this->stopwatch->lap(PlanStep::Naming);
        $handed = new ShardHandoff($this->adapters, $this->settings, $this->setup, $this->stopwatch)
            ->of($plan, $map, $history, $at, $keys, $held, $warming);

        return $handed instanceof CannotJudge ? $handed : $plan;
    }

    /** The plan's briefing, with what the holding tests of each held unit its shards hold cover (ADR-0161). */
    private function heldBriefed(Briefing $standing, Shards $shards, CoverageMap $map): Briefing
    {
        $briefed = new HeldCoverage($this->adapters, $this->settings->reach()->held()->coverage())
            ->briefed($standing, $shards, $map);
        $this->stopwatch->lap(PlanStep::HeldCoverage);

        return $briefed;
    }

    private function unitsOf(UnitResults $results): Units
    {
        $units = Units::none();

        foreach ($results as $result) {
            $units = $units->with($result->unit());
        }

        return $units;
    }

    /**
     * What the plan measures of the first run of these units, untimed so
     * far; nothing in a quick round, whose one shard no estimate cuts.
     */
    private function firstRun(bool $quick, CoverageMap $map, Units $untimed, Units $toRun): FirstRun
    {
        return $quick ? FirstRun::unmeasured() : new FirstRuns(
            $this->adapters,
            $this->settings->shards()->planning()->startUpSamples(),
            $this->settings->shards()->costs()->firstRunShape(),
        )->measured($map, $untimed, $this->made($map, $toRun));
    }

    /**
     * Every mutant the runner makes of each file of these units, made once as
     * the plan is made and kept for every shard to number its own by
     * (ADR-0306): where each starts. None where the runner numbers alike
     * whichever it makes, or could not make them: each part that makes some
     * lines of a file then makes the file whole itself, and says so.
     */
    private function made(CoverageMap $map, Units $units): MutantSites
    {
        $made = $this->adapters->runner->behaviour()->opening()->made(
            StartUpTiming::filesOf($map, $units),
            $this->adapters->narrowing->mutators(),
            $this->adapters->withheld,
        );

        return $made instanceof MutantSites ? $made : MutantSites::none();
    }
}
