<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Runner;

/** How a process a runner's shell started ended. */
enum Ending
{
    /** It finished, and exited 0. */
    case Succeeded;

    /** It finished, and exited otherwise, or could not start. */
    case Failed;

    /** It finished, and exited otherwise, once the system had killed a process of it for memory. */
    case KilledForMemory;

    /** It was stopped at its deadline. */
    case Stopped;

    /**
     * It was stopped where it made no progress for its silence limit, or a
     * test of it ran past the limit of its own (see SilenceLimit).
     */
    case Silenced;

    /**
     * It was halted where it ran past the time its pool started no more
     * commands by its grace, before its own deadline: its run tells nothing
     * (ADR-0197).
     */
    case Halted;
}
