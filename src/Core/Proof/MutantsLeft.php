<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Proof;

use function max;

/**
 * How many of its unit's mutants the record of a unit that did not run to
 * the end does not hold (ADR-0343); none where the record does not say.
 */
final readonly class MutantsLeft
{
    private function __construct(private int $mutants)
    {
    }

    public static function none(): self
    {
        return new self(0);
    }

    /** This many mutants; none where the count is below none. */
    public static function of(int $mutants): self
    {
        return new self(max(0, $mutants));
    }

    public function count(): int
    {
        return $this->mutants;
    }
}
