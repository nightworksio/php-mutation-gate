<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Plan;

use function count;
use function min;

use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Mutant\NativeIds;
use NightWorksIO\MutationGate\Core\Proof\Keys;
use NightWorksIO\MutationGate\Core\Proof\Proof;
use NightWorksIO\MutationGate\Core\Proof\Proofs;
use NightWorksIO\MutationGate\Core\Proof\Proven;
use NightWorksIO\MutationGate\Core\Proof\Unkeyed;
use NightWorksIO\MutationGate\Core\Proof\Unproved;
use NightWorksIO\MutationGate\Core\Unit\Units;
use NightWorksIO\MutationGate\Core\Verdict\Origin;
use NightWorksIO\MutationGate\Core\Verdict\UnitResult;
use NightWorksIO\MutationGate\Core\Verdict\UnitResults;

/**
 * Of the units a run considers, those a proof whose key still matches
 * already covers, and those left to run. The default branch's proof is taken
 * before the run's own scope's, and where the two disagree the unit runs. A
 * unit with no key always runs. A unit left to run whose key a record of
 * an earlier run that did not reach its end holds carries that record, whose
 * mutants it need not run again (ADR-0343).
 *
 * @internal
 */
final readonly class Proving
{
    private function __construct(
        private UnitResults $proved,
        private Units $toRun,
        private Paths $ownScope,
        private Proofs $records,
        private NativeIds $settled,
        private LeftToRun $left,
    ) {
    }

    /**
     * @param Proofs $defaultBranch the proofs of the default branch's ledger
     * @param Proofs $own           the proofs of the run's own scope, where that is not the default branch
     * @param Proofs $unfinished    the records of units that did not run to the end, the default branch's first
     * @param Proven $natives       what holds the native ids of each record's mutants
     */
    public static function of(
        Units $considered,
        Keys $keys,
        Proofs $defaultBranch,
        Proofs $own,
        Proofs $unfinished,
        Proven $natives,
    ): self {
        $proved = [];
        $toRun = [];
        $ownScope = [];
        $records = [];
        $left = LeftToRun::whole();
        $settled = NativeIds::none();

        foreach ($considered as $unit) {
            $proof = self::proofOf($keys->keyOf($unit->path()), $defaultBranch, $own);

            if ($proof instanceof Proof) {
                $proved[] = UnitResult::fromProof($unit, Origin::Proved, $proof);
                if (! $defaultBranch->has($proof->key())) {
                    $ownScope[] = $unit->path();
                }

                continue;
            }

            $toRun[] = $unit;

            foreach (self::recordOf($keys->keyOf($unit->path()), $unfinished) as $record) {
                $records[] = $record;
                $settled = $settled->and($natives->nativesOf($record->key()));
                $left = self::leaving($left, $unit->path(), $record, $natives);
            }
        }

        return new self(
            UnitResults::of(...$proved),
            Units::of(...$toRun),
            Paths::of(...$ownScope),
            Proofs::of(...$records),
            $settled,
            $left,
        );
    }

    public function proved(): UnitResults
    {
        return $this->proved;
    }

    public function toRun(): Units
    {
        return $this->toRun;
    }

    /** The records of the units left to run that an earlier run that did not reach its end left (ADR-0343). */
    public function records(): Proofs
    {
        return $this->records;
    }

    /** The native ids of the mutants the records of the units left to run already judged. */
    public function settled(): NativeIds
    {
        return $this->settled;
    }

    /**
     * How much of each unit left to run a run that leaves out the mutants its
     * record names still has to mutate (ADR-0343).
     */
    public function left(): LeftToRun
    {
        return $this->left;
    }

    /** How many proofs it takes come from the run's own scope rather than the default branch's. */
    public function ownScopeProofs(): int
    {
        return $this->ownScope->count();
    }

    /** The units whose results come from the run's own scope rather than the default branch's. */
    public function ownScopeUnits(): Paths
    {
        return $this->ownScope;
    }

    /**
     * These, the unit running the mutants its record does not hold and those
     * the record holds but names no native id of, where the record says how
     * many it left; whole where it does not.
     */
    private static function leaving(LeftToRun $left, Path $unit, Proof $record, Proven $natives): LeftToRun
    {
        $unjudged = $natives->leftOf($record->key())->count();
        $held = count($record->ids());
        $named = min($held, count($natives->nativesOf($record->key())));

        return $unjudged > 0 ? $left->with($unit, $unjudged + $held - $named, $unjudged + $held) : $left;
    }

    /**
     * The record under a unit's key, where one holds it; none for a unit with no key.
     *
     * @return list<Proof>
     */
    private static function recordOf(Digest|Unkeyed $key, Proofs $unfinished): array
    {
        $record = $key instanceof Digest ? $unfinished->proofFor($key) : $key;

        return $record instanceof Proof ? [$record] : [];
    }

    /**
     * The proof under a key, the default branch's before the run's own; none
     * where the two disagree, since the same code then gave two answers and
     * neither is used (ADR-0007).
     */
    private static function proofOf(Digest|Unkeyed $key, Proofs $defaultBranch, Proofs $own): Proof|Unproved|Unkeyed
    {
        if (! $key instanceof Digest) {
            return $key;
        }

        $trusted = $defaultBranch->proofFor($key);
        $owned = $own->proofFor($key);

        return match (true) {
            $trusted instanceof Proof && $owned instanceof Proof
                && count($trusted->disagreeingWith($owned)) > 0 => Unproved::key($key),
            $trusted instanceof Proof => $trusted,
            default => $owned,
        };
    }
}
