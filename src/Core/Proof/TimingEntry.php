<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Proof;

use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Format\Node;
use NightWorksIO\MutationGate\Core\Format\NotInShape;
use NightWorksIO\MutationGate\Core\Time\Instant;
use NightWorksIO\MutationGate\Core\Time\Seconds;

/**
 * One timing as a ledger's `timings` holds it, by its unit: its seconds, its
 * runner, when it was measured and the gate that measured it, and that it was
 * learned as its whole unit would take (ADR-0354). An entry without that mark
 * is one a gate before it learned, and reads as none (ADR-0356).
 *
 * @internal the shape of a ledger's timings
 *
 * @phpstan-type TimingRecord array{seconds: float, runner: string, at: string, measuredBy?: string, wholeUnit: true}
 */
final readonly class TimingEntry
{
    /** Where a timing says it was learned as its whole unit would take. */
    public const string WHOLE_UNIT = 'wholeUnit';

    /** @return TimingRecord */
    public static function of(Timing $timing): array
    {
        return [
            LedgerFile::SECONDS => $timing->seconds()->toTheMillisecond(),
            LedgerFile::RUNNER => $timing->runner(),
            LedgerFile::AT => $timing->at()->value(),
            ...$timing->gate()->isRecorded() ? [LedgerFile::GATE => $timing->gate()->value()] : [],
            self::WHOLE_UNIT => true,
        ];
    }

    /** @return list<Timing> the timing an entry holds, or none where it is malformed or not of its whole unit */
    public static function read(string $unit, Node $entry): array
    {
        try {
            return ! $entry->field(self::WHOLE_UNIT)->boolean() ? [] : [Timing::of(
                Path::of($unit),
                self::secondsIn($entry),
                $entry->field(LedgerFile::RUNNER)->text(),
                self::instantIn($entry),
            )->measuredBy(
                $entry->field(LedgerFile::GATE)->isPresent()
                    ? GateRelease::spelt($entry->field(LedgerFile::GATE)->text())
                    : GateRelease::unrecorded(),
            )];
        } catch (NotInShape) {
            return [];
        }
    }

    /** @throws NotInShape */
    private static function secondsIn(Node $entry): Seconds
    {
        $seconds = $entry->field(LedgerFile::SECONDS)->number();

        return $seconds >= 0.0
            ? Seconds::of($seconds)
            : throw NotInShape::at($entry->field(LedgerFile::SECONDS)->at(), 'a duration');
    }

    /** @throws NotInShape */
    private static function instantIn(Node $entry): Instant
    {
        $instant = Instant::parse($entry->field(LedgerFile::AT)->text());

        return $instant instanceof CannotJudge
            ? throw NotInShape::at($entry->field(LedgerFile::AT)->at(), 'an instant')
            : $instant;
    }
}
