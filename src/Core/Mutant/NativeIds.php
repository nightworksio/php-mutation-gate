<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Mutant;

use function array_values;

use ArrayIterator;

use function count;

use Countable;
use IteratorAggregate;
use Traversable;

/**
 * Mutants by the id their runner gives them, each once, in the order they
 * were added: what a run is told to leave out, where an earlier run judged
 * them already (ADR-0343).
 *
 * @implements IteratorAggregate<int, string>
 */
final readonly class NativeIds implements Countable, IteratorAggregate
{
    /** @param array<string, string> $ids each under itself */
    private function __construct(private array $ids)
    {
    }

    public static function none(): self
    {
        return new self([]);
    }

    public static function of(string ...$ids): self
    {
        $collected = [];

        foreach ($ids as $id) {
            $collected[$id] = $id;
        }

        return new self($collected);
    }

    /** These ids, then those not among them. */
    public function and(self $those): self
    {
        return new self($this->ids + $those->ids);
    }

    public function count(): int
    {
        return count($this->ids);
    }

    /** @return Traversable<int, string> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator(array_values($this->ids));
    }
}
