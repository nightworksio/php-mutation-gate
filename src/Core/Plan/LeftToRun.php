<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Plan;

use function array_key_exists;

use NightWorksIO\MutationGate\Core\File\Path;

/**
 * How much of each unit a run still has to mutate, where the record an
 * earlier run that did not reach its end left of the unit holds the rest
 * (ADR-0343): of all the unit's mutants, those the record does not hold. A
 * unit it names nothing of runs whole.
 *
 * @internal
 */
final readonly class LeftToRun
{
    /** @param array<string, array{int, int}> $shares the mutants to run and all the unit's mutants, by its path */
    private function __construct(private array $shares)
    {
    }

    /** Every unit runs whole. */
    public static function whole(): self
    {
        return new self([]);
    }

    /** These, a unit running this many of all its mutants; whole where it has none or runs every one. */
    public function with(Path $unit, int $run, int $all): self
    {
        return $run > 0 && $run < $all ? new self([...$this->shares, $unit->value() => [$run, $all]]) : $this;
    }

    /** The unit, weighed at the share of its cost its mutants left to run are of all of them. */
    public function weighing(Weighed $unit): Weighed
    {
        $path = $unit->unit()->path()->value();

        if (! array_key_exists($path, $this->shares)) {
            return $unit;
        }

        [$run, $all] = $this->shares[$path];

        return $unit->sharedAs((float) $run, (float) $all);
    }
}
