<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Plan;

use function max;

use NightWorksIO\MutationGate\Core\Time\Seconds;

/**
 * What a shard spends before its share of the cost: its setup, and the
 * opening run of the suite its runner pays first. A cut into parts of the
 * test files opens each shard on its own part, so its shards share the
 * opening run between them; any other cut opens each shard on the whole
 * suite (ADR-0340).
 *
 * @internal
 */
final readonly class ShardOverhead
{
    private function __construct(private Seconds $setup, private Seconds $opening, private bool $shared)
    {
    }

    /** A shard's overhead of this setup alone. */
    public static function of(Seconds $setup): self
    {
        return new self($setup, Seconds::none(), shared: false);
    }

    /** This overhead, its opening run this much longer. */
    public function opening(Seconds $run): self
    {
        return new self($this->setup, Seconds::of($this->opening->seconds() + $run->seconds()), $this->shared);
    }

    /** This overhead, its opening run shared between the shards of a cut. */
    public function sharedOut(): self
    {
        return new self($this->setup, $this->opening, shared: true);
    }

    /** What each shard pays where a cut makes this many of them. */
    public function at(int $count): float
    {
        return $this->fixed() + $this->shared() / max(1, $count);
    }

    /** What each shard pays whatever the count: its setup and the opening run it pays alone. */
    public function own(): float
    {
        return $this->shared ? 0.0 : $this->opening->seconds();
    }

    /** What every shard pays apart from its share of the opening run. */
    public function fixed(): float
    {
        return $this->setup->seconds() + $this->own();
    }

    /** The opening run the shards of a cut share between them; none where each pays it whole. */
    public function shared(): float
    {
        return $this->shared ? $this->opening->seconds() : 0.0;
    }

    /** What one shard pays where it is the only one: its setup and the whole opening run. */
    public function whole(): float
    {
        return $this->setup->seconds() + $this->opening->seconds();
    }
}
