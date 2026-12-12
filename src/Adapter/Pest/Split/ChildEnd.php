<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Split;

/**
 * How a split stream's child came out of a test (ADR-0117).
 *
 * @internal
 */
enum ChildEnd
{
    case Passed;
    case Failed;
    case Ended;
    case TimedOut;

    /**
     * SIGKILL ended it before it wrote how its test went, or the stream it was
     * forked in stopped before anything wrote how: something other than its
     * test ended it.
     */
    case Lost;

    /** Whether it kills its mutant, where the parent passed the test. */
    public function kills(): bool
    {
        return $this === self::Failed || $this === self::Ended;
    }

    /** Whether it decides its mutant: killed, ended or timed out. */
    public function decides(): bool
    {
        return $this !== self::Passed && $this !== self::Lost;
    }
}
