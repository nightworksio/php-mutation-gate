<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Runner;

use NightWorksIO\MutationGate\Core\Cost\StepTimes;
use NightWorksIO\MutationGate\Core\Mutant\Evidences;
use NightWorksIO\MutationGate\Core\Mutant\MadeLines;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\OutOfTime;
use NightWorksIO\MutationGate\Core\Mutant\Reason;
use NightWorksIO\MutationGate\Core\Mutant\Unreported;
use NightWorksIO\MutationGate\Core\Verdict\Warnings;

/**
 * What a mutation run reported: every mutant it has a record of, and how many
 * it skipped without one. Infection skips a mutant whose covering tests take
 * longer than its timeout, and names it only in a count; those mutants are
 * unjudged, with no id. It may warn of what the run did besides, and name
 * the steps its time went to, where the runner times its own (ADR-0016),
 * and give the evidence of its kills (ADR-0014), by which a kill no test is
 * named for is judged (ADR-0014).
 */
final readonly class MutationResult
{
    private function __construct(
        private Mutants $mutants,
        private int $skipped,
        private Warnings $warnings,
        private StepTimes $steps,
        private Evidences $evidence,
        private MadeLines $made,
    ) {
    }

    public static function of(Mutants $mutants, int $skipped): self
    {
        return new self($mutants, $skipped, Warnings::none(), StepTimes::none(), Evidences::none(), MadeLines::whole());
    }

    /** These mutants, none skipped. */
    public static function skippingNone(Mutants $mutants): self
    {
        return self::of($mutants, 0);
    }

    /**
     * This result with these mutants in place of its own: what it skipped,
     * warned of and timed kept, and the evidence of each mutant given again
     * as it was, none of one another took the place of.
     */
    public function withMutants(Mutants $mutants): self
    {
        $evidence = $this->evidence->keptFor($this->mutants, $mutants);

        return new self($mutants, $this->skipped, $this->warnings, $this->steps, $evidence, $this->made);
    }

    /**
     * This result of a run its deadline stopped: each mutant the run never
     * told of, and each it told of as survived, unjudged by the deadline,
     * before its own run finished. A kill stands: a test failed to make it.
     * A survival does not: a child the stop ended reads as a test that
     * passed, as one a crash ended does (ADR-0330).
     */
    public function stoppedAtDeadline(): self
    {
        return $this->leaving(OutOfTime::BeforeRunning);
    }

    /**
     * This result of a run that crashed: each mutant the run never told of,
     * and each it told of as survived, unjudged by the crash, for a later
     * wave to judge. A kill stands: a test failed to make it. A survival
     * does not: a child a stray signal ended reads as a test that passed
     * (ADR-0330).
     */
    public function crashed(): self
    {
        return $this->leaving(OutOfTime::Crashed);
    }

    /** Whether a crash left any of its mutants unjudged. */
    public function hasCrashed(): bool
    {
        foreach ($this->mutants as $mutant) {
            $reason = $mutant->reason();

            if ($reason instanceof Reason && $reason->outOfTime() === OutOfTime::Crashed) {
                return true;
            }
        }

        return false;
    }

    /**
     * This result, with a later run's after it, as a shard's groups of units each run apart join (ADR-0074):
     * its mutants, what it skipped, warned of, timed and kept as evidence, each after this one's.
     */
    public function and(self $later): self
    {
        $mutants = $this->mutants;

        foreach ($later->mutants as $mutant) {
            $mutants = $mutants->with($mutant);
        }

        return new self(
            $mutants,
            $this->skipped + $later->skipped,
            $this->warnings->and($later->warnings),
            $this->steps->and($later->steps),
            $this->evidence->and($later->evidence),
            $this->made->and($later->made),
        );
    }

    /** This result, warning of these as well, after what it warned of already. */
    public function withWarnings(Warnings $warnings): self
    {
        return new self(
            $this->mutants,
            $this->skipped,
            $this->warnings->and($warnings),
            $this->steps,
            $this->evidence,
            $this->made,
        );
    }

    /** What the run warns of beside its mutants, such as a warm worker its guard dropped (ADR-0023). */
    public function warnings(): Warnings
    {
        return $this->warnings;
    }

    /** This result, its time having gone to these steps as well, after those it named already. */
    public function withSteps(StepTimes $steps): self
    {
        return new self(
            $this->mutants,
            $this->skipped,
            $this->warnings,
            $this->steps->and($steps),
            $this->evidence,
            $this->made,
        );
    }

    /** This result, its time having gone to these steps first, before those it named already. */
    public function withStepsBefore(StepTimes $earlier): self
    {
        return new self(
            $this->mutants,
            $this->skipped,
            $this->warnings,
            $earlier->and($this->steps),
            $this->evidence,
            $this->made,
        );
    }

    /** The steps the run's time went to, timed from when it began; none where the runner times none. */
    public function steps(): StepTimes
    {
        return $this->steps;
    }

    /** This result, with the evidence of these kills as well, the later winning for a mutant both name. */
    public function withEvidence(Evidences $evidence): self
    {
        return new self(
            $this->mutants,
            $this->skipped,
            $this->warnings,
            $this->steps,
            $this->evidence->and($evidence),
            $this->made,
        );
    }

    /** The evidence of its kills, by each mutant's id; none of a mutant the runner gave none of. */
    public function evidence(): Evidences
    {
        return $this->evidence;
    }

    /** This result, its runner having made the mutants of these lines alone (ADR-0193). */
    public function withMade(MadeLines $made): self
    {
        return new self(
            $this->mutants,
            $this->skipped,
            $this->warnings,
            $this->steps,
            $this->evidence,
            $made,
        );
    }

    /** The lines the runner made mutants on, where it made some files on some lines alone. */
    public function made(): MadeLines
    {
        return $this->made;
    }

    public function mutants(): Mutants
    {
        return $this->mutants;
    }

    /** How many mutants were skipped with no record. */
    public function skipped(): int
    {
        return $this->skipped;
    }

    /** This result, each mutant the run never told of, and each it told of as survived, unjudged for this reason. */
    private function leaving(OutOfTime $why): self
    {
        $left = [];

        foreach ($this->mutants as $mutant) {
            $untold = $mutant->status() === MutantStatus::Unjudged && $mutant->reason() instanceof Unreported;
            $left = $untold || $mutant->status() === MutantStatus::Survived
                ? [...$left, $mutant->unjudged($why)]
                : $left;
        }

        return $this->withMutants($this->mutants->replacing(Mutants::of(...$left)));
    }
}
