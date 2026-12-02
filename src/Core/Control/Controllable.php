<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Control;

use NightWorksIO\MutationGate\Core\Mutant\Evidences;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\Reason;
use NightWorksIO\MutationGate\Core\Test\TestId;

/**
 * The mutants of a run a control may judge: those no split stream judged, a
 * stream's verdicts needing no control (ADR-0117), and those a stream timed
 * out at a test it names, which that test's control alone confirms
 * (ADR-0339).
 *
 * @internal
 */
final readonly class Controllable
{
    public static function among(Mutants $mutants, Evidences $evidence): Mutants
    {
        $controllable = [];

        foreach ($mutants as $mutant) {
            if (self::stoppedAtATest($mutant) || ! $evidence->of($mutant->id())->isStreamed()) {
                $controllable[] = $mutant;
            }
        }

        return Mutants::of(...$controllable);
    }

    private static function stoppedAtATest(Mutant $mutant): bool
    {
        $reason = $mutant->reason();

        return $mutant->status() === MutantStatus::TimedOut
            && $reason instanceof Reason
            && $reason->stoppedAt() instanceof TestId;
    }
}
