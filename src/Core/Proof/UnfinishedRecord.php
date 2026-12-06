<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Proof;

use function array_map;

use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\Format\Node;
use NightWorksIO\MutationGate\Core\Format\NotInShape;
use NightWorksIO\MutationGate\Core\NotGiven;

use function sprintf;

/**
 * The records of units that did not run to the end, as a ledger's optional
 * `unfinished` section holds them (ADR-0343): by the key a proof of the unit
 * would have, each written as a proof's entry is, through the same shared
 * tables. An entry under no key, or one not in shape, is passed over.
 *
 * @internal
 */
final readonly class UnfinishedRecord
{
    /** These, with each record the section holds and the native ids its natives section names for it. */
    public static function read(Node $section, Node $natives, ProofsRead $read, Proven $proven): Proven
    {
        try {
            $entries = $section->entries();
        } catch (NotInShape) {
            return $proven;
        }

        foreach ($entries as $key => $entry) {
            $record = self::recordIn(sprintf('%s', $key), $entry, $read);
            $proven = $record instanceof Proof
                ? $proven->withUnfinished($record, ...self::nativesIn($natives->field(sprintf('%s', $key))))
                : $proven;
        }

        return $proven;
    }

    /** @return list<string> the native ids an entry names; none where it names none or is not in shape */
    private static function nativesIn(Node $entry): array
    {
        try {
            return array_map(static fn(Node $native): string => $native->text(), $entry->items());
        } catch (NotInShape) {
            return [];
        }
    }

    private static function recordIn(string $key, Node $entry, ProofsRead $read): Proof|NotGiven
    {
        try {
            return Digest::isSha256($key) ? ProofRecord::read(Digest::of($key), $entry, $read) : NotGiven::value();
        } catch (NotInShape) {
            return NotGiven::value();
        }
    }
}
