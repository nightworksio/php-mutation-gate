<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Proof;

use NightWorksIO\MutationGate\Core\File\Digest;

/**
 * What one scope's ledger proves: its proofs, and the proofs another scope's
 * passing run lends it, which prove a unit only where their key matches and
 * are never written with it (ADR-0198).
 */
final readonly class Proven
{
    private function __construct(private Proofs $proofs, private Proofs $lent)
    {
    }

    public static function none(): self
    {
        return new self(Proofs::none(), Proofs::none());
    }

    public function proofs(): Proofs
    {
        return $this->proofs;
    }

    /** These proofs and this one. */
    public function withProof(Proof $proof): self
    {
        return new self($this->proofs->with($proof), $this->lent);
    }

    /**
     * These proofs and those; a key these prove already keeps its own proof,
     * unless only theirs recorded every killer.
     */
    public function withProofs(Proofs $proofs): self
    {
        return new self(Proofs::of(...$this->proofs, ...$proofs), $this->lent);
    }

    /** These proofs without the one under a key, such as one a fresh result disagrees with. */
    public function withoutProof(Digest $key): self
    {
        return new self($this->proofs->without($key), $this->lent);
    }

    /** These, also lent those proofs, which prove a unit only where their key matches; none is written. */
    public function lending(Proofs $lent): self
    {
        return new self($this->proofs, Proofs::of(...$this->lent, ...$lent));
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
        );
    }
}
