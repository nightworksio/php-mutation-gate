<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Proof;

use NightWorksIO\MutationGate\Core\File\Digest;

/**
 * What one scope's ledger proves: its proofs, and the proofs another scope's
 * passing run lends it, which prove a unit only where their key matches and
 * are never written with it (ADR-0198). Beside its proofs it keeps the
 * records of units that did not run to the end, each holding the mutants it
 * judged under the key a proof of the unit would have; they are never proofs
 * (ADR-0343).
 */
final readonly class Proven
{
    private function __construct(private Proofs $proofs, private Proofs $lent, private Proofs $unfinished)
    {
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
        return new self($this->proofs->with($proof), $this->lent, $this->unfinished->without($proof->key()));
    }

    /**
     * These proofs and those; a key these prove already keeps its own proof,
     * unless only theirs recorded every killer.
     */
    public function withProofs(Proofs $proofs): self
    {
        return new self(Proofs::of(...$this->proofs, ...$proofs), $this->lent, $this->unfinished);
    }

    /** These proofs without the one under a key, such as one a fresh result disagrees with. */
    public function withoutProof(Digest $key): self
    {
        return new self($this->proofs->without($key), $this->lent, $this->unfinished);
    }

    /** These, also lent those proofs, which prove a unit only where their key matches; none is written. */
    public function lending(Proofs $lent): self
    {
        return new self($this->proofs, Proofs::of(...$this->lent, ...$lent), $this->unfinished);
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
        );
    }

    /**
     * These, with the record of a unit that did not run to the end, in place
     * of any record held under its key (ADR-0343).
     */
    public function withUnfinished(Proof $unfinished): self
    {
        return new self(
            $this->proofs,
            $this->lent,
            $this->unfinished->without($unfinished->key())->with($unfinished),
        );
    }

    /** The records of units that did not run to the end, by key; never proofs (ADR-0343). */
    public function unfinished(): Proofs
    {
        return $this->unfinished;
    }
}
