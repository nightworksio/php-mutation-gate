<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Proof;

use function array_key_exists;

use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\Mutant\NativeIds;

/**
 * What one scope's ledger proves: its proofs, and the proofs another scope's
 * passing run lends it, which prove a unit only where their key matches and
 * are never written with it (ADR-0198). Beside its proofs it keeps the
 * records of units that did not run to the end, each holding the mutants it
 * judged under the key a proof of the unit would have; they are never proofs
 * (ADR-0344).
 */
final readonly class Proven
{
    /**
     * @param array<string, NativeIds>   $natives each record's mutants' native ids, by the record's key
     * @param array<string, MutantsLeft> $left    how many of its unit's mutants each record does not hold, by its key
     */
    private function __construct(
        private Proofs $proofs,
        private Proofs $lent,
        private Proofs $unfinished,
        private array $natives = [],
        private array $left = [],
    ) {
    }

    public static function none(): self
    {
        return new self(Proofs::none(), Proofs::none(), Proofs::none());
    }

    public function proofs(): Proofs
    {
        return $this->proofs;
    }

    /** These proofs and this one, in place of any record of the unit under its key that did not run to the end. */
    public function withProof(Proof $proof): self
    {
        $natives = $this->natives;
        $left = $this->left;
        unset($natives[$proof->key()->value()], $left[$proof->key()->value()]);

        return new self(
            $this->proofs->with($proof),
            $this->lent,
            $this->unfinished->without($proof->key()),
            $natives,
            $left,
        );
    }

    /**
     * These proofs and those; a key these prove already keeps its own proof,
     * unless only theirs recorded every killer.
     */
    public function withProofs(Proofs $proofs): self
    {
        return new self(
            Proofs::of(...$this->proofs, ...$proofs),
            $this->lent,
            $this->unfinished,
            $this->natives,
            $this->left,
        );
    }

    /** These proofs without the one under a key, such as one a fresh result disagrees with. */
    public function withoutProof(Digest $key): self
    {
        return new self($this->proofs->without($key), $this->lent, $this->unfinished, $this->natives, $this->left);
    }

    /** These, also lent those proofs, which prove a unit only where their key matches; none is written. */
    public function lending(Proofs $lent): self
    {
        return new self(
            $this->proofs,
            Proofs::of(...$this->lent, ...$lent),
            $this->unfinished,
            $this->natives,
            $this->left,
        );
    }

    /** The proofs another scope's passing run lends; none where none does. */
    public function lent(): Proofs
    {
        return $this->lent;
    }

    /** These and another scope's, read together: a key both prove keeps these ones'. */
    public function and(self $other): self
    {
        return new self(
            Proofs::of(...$this->proofs, ...$other->proofs),
            Proofs::of(...$this->lent, ...$other->lent),
            Proofs::of(...$this->unfinished, ...$other->unfinished),
            $this->natives + $other->natives,
            $this->left + $other->left,
        );
    }

    /**
     * These, with the record of a unit that did not run to the end and the
     * native ids of the mutants it judged, in place of any record held under
     * its key and of what that one left (ADR-0344).
     */
    public function withUnfinished(Proof $unfinished, NativeIds $natives): self
    {
        $left = $this->left;
        unset($left[$unfinished->key()->value()]);

        return new self(
            $this->proofs,
            $this->lent,
            $this->unfinished->without($unfinished->key())->with($unfinished),
            [...$this->natives, $unfinished->key()->value() => $natives],
            $left,
        );
    }

    /** These, the record under a key leaving this many of its unit's mutants unjudged (ADR-0344). */
    public function leaving(Digest $key, MutantsLeft $left): self
    {
        return new self(
            $this->proofs,
            $this->lent,
            $this->unfinished,
            $this->natives,
            [...$this->left, $key->value() => $left],
        );
    }

    /** How many of its unit's mutants the record under a key does not hold; none where it says none. */
    public function leftOf(Digest $key): MutantsLeft
    {
        return array_key_exists($key->value(), $this->left) ? $this->left[$key->value()] : MutantsLeft::none();
    }

    /** The native ids of the mutants the record under a key judged; none where it names none. */
    public function nativesOf(Digest $key): NativeIds
    {
        return array_key_exists($key->value(), $this->natives) ? $this->natives[$key->value()] : NativeIds::none();
    }

    /** The records of units that did not run to the end, by key; never proofs (ADR-0344). */
    public function unfinished(): Proofs
    {
        return $this->unfinished;
    }
}
