<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Recording;

/**
 * Why the split streams left a mutant for a run of its own: the first
 * reason its covering tests gave (ADR-0117, ADR-0349, ADR-0353).
 *
 * @internal
 */
enum OwnRunCause: string
{
    /** The test that killed its child touched what a child shares with its parent. */
    case TouchedShared = 'touched-shared';

    /** The stream's process loaded its file before its schema was served. */
    case Unserved = 'loaded-before-schema';

    /** A covering test did not pass in the stream's parent, or no stream ran it. */
    case NotPassed = 'not-passed';

    /** A covering test forked nothing for it. */
    case Fallback = 'forked-nothing';

    /** Its child in a covering test ended without writing how it came out. */
    case Lost = 'lost';

    /** What a note says of the mutants it left. */
    public function said(): string
    {
        return match ($this) {
            self::TouchedShared => 'their killing test touched what a child shares with its parent',
            self::Unserved => 'their file loaded before its schema was served',
            self::NotPassed => 'a covering test did not pass in the parent',
            self::Fallback => 'a covering test forked nothing',
            self::Lost => 'a child ended without writing how it came out',
        };
    }
}
