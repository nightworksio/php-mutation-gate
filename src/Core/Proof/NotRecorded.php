<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Proof;

use NightWorksIO\MutationGate\Core\NotGiven;

/**
 * A unit's result that is not kept as a proof, and why: it did not run to the end, or it has no key. One that did
 * not run to the end but judged some of its mutants carries the record of those, under the key a proof of it would
 * have (ADR-0343).
 *
 * @internal
 */
final readonly class NotRecorded
{
    private function __construct(private string $why, private Proof|NotGiven $record)
    {
    }

    public static function because(string $why): self
    {
        return new self($why, NotGiven::value());
    }

    /** Why a unit is not kept as a proof, with the record of the mutants it judged. */
    public static function unfinished(string $why, Proof $record): self
    {
        return new self($why, $record);
    }

    /** The record of the mutants a unit that did not run to the end judged; none where it judged none. */
    public function record(): Proof|NotGiven
    {
        return $this->record;
    }

    public function why(): string
    {
        return $this->why;
    }
}
