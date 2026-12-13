<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Cost;

use function array_column;
use function array_sum;
use function count;
use function max;

use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\OutOfTime;
use NightWorksIO\MutationGate\Core\Proof\Measurement;
use NightWorksIO\MutationGate\Core\Proof\Timing;
use NightWorksIO\MutationGate\Core\Proof\Timings;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Unit\Units;

/**
 * What a finished shard teaches: the time it spent mutating, shared among the
 * units whose mutants it ran, in proportion to those mutants' durations.
 * Mutants run side by side, so their durations add up to a multiple of the
 * time the runner was held, and the share turns them back into runner time. A
 * mutant with no duration of its own, as every mutant of Infection's is,
 * stands in with the time the tests covering its line took. A unit none of
 * whose mutants ran, because its part of the test files reached none or the
 * budget ran out first, learns nothing from the shard (ADR-0341). A unit the
 * budget left mutants of learns its share as the whole unit would have
 * taken: scaled by its mutants run and left over those run (ADR-0354). Where
 * nothing that ran was timed at all, the units that ran share the time
 * equally.
 *
 * @internal
 */
final readonly class Shares
{
    public static function of(Units $units, Mutants $mutants, CoverageMap $coverage, Measurement $measured): Timings
    {
        $ran = [];

        foreach ($units as $unit) {
            if (self::ranAny($unit->path(), $mutants)) {
                $ran[] = [$unit->path(), self::weightOf($unit->path(), $mutants, $coverage)];
            }
        }

        $total = array_sum(array_column($ran, 1));
        $timings = [];

        foreach ($ran as [$path, $weight]) {
            $share = $total > 0.0 ? $weight / $total : 1 / count($ran);
            $timings[] = Timing::of(
                $path,
                Seconds::of($measured->spent()->seconds() * $share * self::wholeOf($path, $mutants)),
                $measured->runner(),
                $measured->at(),
            )->measuredBy($measured->gate());
        }

        return Timings::of(...$timings);
    }

    private static function ranAny(Path $unit, Mutants $mutants): bool
    {
        foreach ($mutants as $mutant) {
            if (self::isOf($mutant, $unit) && $mutant->status()->ran()) {
                return true;
            }
        }

        return false;
    }

    /** How many times its run mutants the unit holds, counting those the budget left unrun or unjudged. */
    private static function wholeOf(Path $unit, Mutants $mutants): float
    {
        $ran = 0;
        $left = 0;

        foreach ($mutants as $mutant) {
            $ran += self::isOf($mutant, $unit) && $mutant->status()->ran() ? 1 : 0;
            $left += self::isOf($mutant, $unit) && OutOfTime::left($mutant) ? 1 : 0;
        }

        return ($ran + $left) / max(1, $ran);
    }

    private static function weightOf(Path $unit, Mutants $mutants, CoverageMap $coverage): float
    {
        $weight = 0.0;

        foreach ($mutants as $mutant) {
            $weight += self::isOf($mutant, $unit) ? MutantTimes::weightOf($mutant, $coverage) : 0.0;
        }

        return $weight;
    }

    /** Whether a mutant is in a unit: in its file, or in a file under the path a held unit names. */
    private static function isOf(Mutant $mutant, Path $unit): bool
    {
        return $mutant->location()->file()->within($unit);
    }
}
