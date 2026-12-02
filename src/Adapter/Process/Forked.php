<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Process;

use Closure;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Runner\Forking;

use function pcntl_fork;

/**
 * A child forked beside the gate: its id in the gate's process, 0 in the
 * child's own, and none where this PHP cannot fork beside the gate or the
 * fork failed, so that whoever asked does the child's work itself.
 *
 * @internal
 */
final readonly class Forked
{
    /** What PHP answers a fork that failed. */
    private const int FAILED = -1;

    /** The child forked beside the gate, where this PHP can fork one there. */
    public static function besideTheGate(): int|NotGiven
    {
        return self::child(forks: Forking::besideTheGate(), fork: pcntl_fork(...));
    }

    /**
     * The child this fork makes where this process forks, and none where it
     * does not or the fork failed.
     *
     * @param Closure(): int $fork
     */
    public static function child(bool $forks, Closure $fork): int|NotGiven
    {
        if (! $forks) {
            return NotGiven::value();
        }

        $child = $fork();

        return $child === self::FAILED ? NotGiven::value() : $child;
    }
}
