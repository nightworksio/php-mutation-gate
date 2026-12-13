<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Recording;

/**
 * What one line of the results file the plugin writes, and the adapter reads, records.
 *
 * @internal
 */
enum RecordEvent: string
{
    /** A mutant Pest made, with its file, lines, mutator, diff and mutated copy. */
    case Planned = 'planned';

    /**
     * A mutant Pest made that leaves its file as one made before it does, which
     * the patched generation loop keeps out of Pest's run, with the fields of a
     * planned one (ADR-0025).
     */
    case Twin = 'twin';

    /** How many mutants Pest made, and the opening run's seconds. */
    case Made = 'made';

    /** A mutant's status as Pest decides it, before its duration is known. */
    case Outcome = 'outcome';

    /** A mutant's final status and duration. */
    case Finished = 'finished';

    /** A test that failed an assertion in a mutant's own process. */
    case Killed = 'killed';

    /** A test that errored in a mutant's own process, rather than fail an assertion. */
    case Errored = 'errored';

    /** The test files a mutant's own run was narrowed to load, by its mutated copy. */
    case Narrowed = 'narrowed';

    /** The seconds a patched run allowed a mutant's own run, by its mutated copy (see MutantTime). */
    case Limited = 'limited';

    /** A patched run left a mutant's filter out, so its own run ran every test it loaded (see MutantTime). */
    case Unfiltered = 'unfiltered';

    /**
     * The silence limit a patched run stopped a mutant's own run at, by its
     * mutated copy, or the test of it that ran past its own limit and that
     * limit (see Silence).
     */
    case Silent = 'silent';

    /** A stream stopped a child of a mutant past its limit in this test, which decided the mutant as timed out. */
    case Overran = 'child-overran';

    /** A mutant's own process had loaded the original file before Pest put the mutant in its place. */
    case Preloaded = 'preloaded';

    /** The arguments Pest started a mutant's own process with, before the plugin ordered its tests. */
    case Arguments = 'arguments';

    /** A replay of a kill's own run stopped after as many tests as the run ran, with their order (see ReplayStop). */
    case Stopped = 'stopped';

    /** How many tests a mutant's own process ran. */
    case Ran = 'ran';

    /** How many tests a mutant's own process was to run, once it ordered them, and the digest of that order. */
    case Ordered = 'ordered';

    /** A mutant's own process ran out of its memory limit. */
    case Exhausted = 'exhausted';

    /** PHP recorded a fatal error in a mutant's own process, as the error log it kept says (see FatalError). */
    case Fatal = 'fatal';

    /** How a mutant's own process ended, as Pest's parent process saw it, by its mutated copy (see Ending). */
    case Ended = 'ended';

    /** A split stream judged the mutant whose copy Pest serves for it, against its own unmutated stream (ADR-0117). */
    case Streamed = 'streamed';

    /** A split stream judged the mutant in its second pass, forking it at every covering test (ADR-0196, ADR-0230). */
    case SecondPass = 'second-pass';

    /**
     * No test of the run's part of the test files covers the mutant, and
     * another part owns it, so the run left it to that part (ADR-0117).
     */
    case Unreached = 'unreached';

    /** The run judged the mutant by the covering tests of its part of the test files, which holds the first. */
    case OwnedPart = 'owned-part';

    /** The run judged the mutant by the covering tests of its part of the test files, another holding the first. */
    case OtherPart = 'other-part';

    /**
     * How many forks of a run's split streams read the state their call
     * left in the parent and in the child, and how many of those found it
     * alike (ADR-0130, H5).
     */
    case ForkStates = 'fork-states';

    /** How many mutants a run's split streams left for runs of their own for one cause (ADR-0355). */
    case OwnRuns = 'own-runs';

    /** The run reached its end. */
    case End = 'end';
}
