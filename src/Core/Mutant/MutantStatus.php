<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Mutant;

/**
 * What a runner reports of one mutant, the same for every runner. A mutant
 * the runner's own config ignored, where the config allows that, is ignored by
 * a native marker. A skipped mutant is one the runner never ran, because its
 * tests alone take as long as its timeout: Infection skips one so, and the
 * Pest adapter skips a mutant on a line that is not executable so.
 */
enum MutantStatus: string
{
    case Killed = 'killed';
    /** A static analyser rejected it, by an error its original does not have (ADR-0020). */
    case KilledByStaticAnalysis = 'killed-by-static-analysis';
    case Survived = 'survived';
    case Uncovered = 'uncovered';
    case TimedOut = 'timed-out';
    case Errored = 'errored';
    case Unjudged = 'unjudged';
    case IgnoredByMarker = 'ignored-by-marker';
    case Skipped = 'skipped';

    /** Its process ran out of the memory `runner.memory` caps it at (ADR-0004). */
    case OutOfMemory = 'out-of-memory';

    /**
     * `outbreak.so` compiled it to its original's op arrays before any test
     * ran, so no test ran on it (ADR-0130).
     */
    case Equivalent = 'equivalent';

    /** Its tests fail without it: the unmutated control that judges it failed (ADR-0008). */
    case FailsUnmutated = 'fails-unmutated';

    /**
     * No test of the shard's part of the test files covers it, and another
     * part owns it, where a run cuts its test files across its shards
     * (ADR-0117): a shard's own outcome, which the verdict merges with every
     * other part's, never a mutant's final status.
     */
    case NotReached = 'not-reached';

    /**
     * The status as a run's answer about the mutant: a kill by static
     * analysis and a kill by a test as one, since whether the analyser
     * checked a mutant before its tests or after them is the run's placement,
     * not the code (ADR-0020). Survivor confirmation reads it,
     * so a survivor killed either way the second time is flaky, and so does
     * the agreement check, which compares two runs' answers (ADR-0007).
     */
    public function answer(): self
    {
        return $this === self::KilledByStaticAnalysis ? self::Killed : $this;
    }

    /** Whether the mutant let the change through: it survived, no test covered it, or no run judged it. */
    public function letsThrough(): bool
    {
        return match ($this) {
            self::Survived, self::Uncovered, self::Unjudged => true,
            self::Killed,
            self::KilledByStaticAnalysis,
            self::TimedOut,
            self::Errored,
            self::IgnoredByMarker,
            self::Equivalent,
            self::Skipped,
            self::OutOfMemory,
            self::FailsUnmutated,
            self::NotReached => false,
        };
    }

    /** Whether the mutant's time ran out: it timed out, or was skipped for taking as long as its timeout. */
    public function ranOutOfTime(): bool
    {
        return $this === self::TimedOut || $this === self::Skipped;
    }

    /** Whether the run spent work on the mutant, reaching a verdict rather than never running it (ADR-0341). */
    public function ran(): bool
    {
        return match ($this) {
            self::Killed,
            self::KilledByStaticAnalysis,
            self::Survived,
            self::Uncovered,
            self::TimedOut,
            self::Errored,
            self::OutOfMemory,
            self::FailsUnmutated => true,
            self::Unjudged, self::IgnoredByMarker, self::Skipped, self::Equivalent, self::NotReached => false,
        };
    }
}
