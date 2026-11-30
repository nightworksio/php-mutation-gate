<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\GitHub;

use function min;

use NightWorksIO\MutationGate\Core\Time\Seconds;

/**
 * When a shard's reporter leaves its progress: at once, and then every so
 * long after the report before, however late that one was left; and how long
 * it sleeps between looks at the clock.
 *
 * @internal
 */
final readonly class ReportTimes
{
    /** The longest the reporter sleeps between two looks at whether the gate is gone, in seconds. */
    private const float NAP = 1.0;

    private function __construct(private float $started, private float $next, private Seconds $every)
    {
    }

    /** The times of a reporter started at this second of the clock, which reports every so long. */
    public static function startedAt(float $now, Seconds $every): self
    {
        return new self($now, $now, $every);
    }

    /** Whether a report is due at this second of the clock. */
    public function isDue(float $now): bool
    {
        return $now >= $this->next;
    }

    /** These times once the report that was due is left: the next is due every so long after it was. */
    public function reported(): self
    {
        return new self($this->started, $this->next + $this->every->seconds(), $this->every);
    }

    /** How long the reporter has run at this second of the clock. */
    public function since(float $now): Seconds
    {
        return Seconds::of($now - $this->started);
    }

    /** How long the reporter sleeps before it looks again: no longer than it reports every, nor than its nap. */
    public function nap(): Seconds
    {
        return Seconds::of(min(self::NAP, $this->every->seconds()));
    }
}
