<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Proof;

use function array_filter;
use function count;

use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\MutantIds;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\ProvedKills;

use function sprintf;

/**
 * Whether a unit's result becomes a proof. Only a unit that ran to the end is
 * recorded as a proof: none of its mutants left unjudged by a budget or a stopped runner,
 * none whose tests fail without it, and none flaky. A unit whose only trouble was mutants that timed out, or
 * that the runner skipped as too slow to judge, ran to the end and is
 * recorded. A unit with no key is never recorded, and a shard that cannot
 * judge records nothing, so it never reaches here.
 *
 * @internal
 */
final readonly class Recording
{
    /**
     * @param Mutants     $mutants every mutant of the unit, as the runner reported them
     * @param ProvedKills $kills   the kills an earlier run's record of the unit holds, judged already (ADR-0343)
     */
    public static function of(
        Digest|Unkeyed $key,
        Path $unit,
        Mutants $mutants,
        MutantIds $flaky,
        Run $run,
        Inputs|Undigested $inputs,
        ProvedKills $kills,
    ): Proof|NotRecorded {
        if ($key instanceof Unkeyed) {
            return NotRecorded::because($key->why());
        }

        $judged = self::judgedIn($mutants, $flaky);
        $unfinished = count($mutants) - count($judged);
        $why = sprintf(
            '%s did not run to the end: %d of its mutants are unjudged, flaky or fail unmutated.',
            $unit->value(),
            $unfinished,
        );

        return match (true) {
            $unfinished === 0 => Proof::held($key, $unit, $mutants, $kills, $run)->withInputs($inputs),
            count($judged) === 0 => NotRecorded::because($why),
            default => NotRecorded::unfinished(
                $why,
                Proof::held($key, $unit, $judged, $kills, $run)->withInputs($inputs),
            ),
        };
    }

    /** The mutants a unit judged: none unjudged, failing unmutated or flaky. */
    private static function judgedIn(Mutants $mutants, MutantIds $flaky): Mutants
    {
        return Mutants::of(...array_filter(
            [...$mutants],
            static fn(Mutant $mutant): bool => $mutant->status() !== MutantStatus::Unjudged
                && $mutant->status() !== MutantStatus::FailsUnmutated
                && ! $flaky->has($mutant->id()),
        ));
    }
}
