<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Verdict;

use function in_array;

use NightWorksIO\MutationGate\Core\NotGiven;

/**
 * Which floors a verdict holds a run to (ADR-0003, ADR-0010, ADR-0021): the
 * trees' and the security sets', as a run off a pull request is held; those
 * and the new code's, as a pull request, a merge group (ADR-0022) and
 * `pre-push` are; the new code's alone, as a `watch` round is, which shows
 * each tree against its floor without holding it; the security sets' alone,
 * as `--security` is; or none, as `--suite` holds a run of one suite's tests
 * alone.
 */
enum HeldTo
{
    case Trees;
    case TreesAndNewCode;
    case NewCode;

    /** The security sets alone, as `--security` holds a run of the security mutators (ADR-0021). */
    case Security;

    /** No floor, as `--suite` holds a run of one suite's tests alone (ADR-0025). */
    case Nothing;

    /**
     * The floors a command names, or, where it names none, those its run
     * decides: a pull request's or merge group's trees and new code, and any
     * other run's trees. A pull request or merge group whose config holds
     * the new code alone (`newCode.alone`, ADR-0337) is held to that alone.
     */
    public static function named(self|NotGiven $named, bool $proposed, bool $newCodeAlone = false): self
    {
        return match (true) {
            $named instanceof self => $named,
            $proposed && $newCodeAlone => self::NewCode,
            $proposed => self::TreesAndNewCode,
            default => self::Trees,
        };
    }

    /** Whether a tree below its floor fails the verdict. */
    public function holdsTrees(): bool
    {
        return $this === self::Trees || $this === self::TreesAndNewCode;
    }

    /** Whether the verdict judges the new code against its floor. */
    public function holdsNewCode(): bool
    {
        return $this === self::TreesAndNewCode || $this === self::NewCode;
    }

    /** Whether a security set below its floor fails the verdict. */
    public function holdsSecurity(): bool
    {
        return in_array($this, [self::Trees, self::TreesAndNewCode, self::Security], strict: true);
    }
}
