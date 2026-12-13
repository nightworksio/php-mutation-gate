<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Plan;

use function max;

use NightWorksIO\MutationGate\Core\Time\Seconds;

/**
 * The wall seconds a job's split streams take over some test files and
 * mutants (ADR-0195, ADR-0196): the parents run each test file once, a
 * mutant whose likely killer the ledger names forks at that test, and a
 * second pass forks each mutant the first left at each covering test, its
 * children's seconds, every mutant's covering tests' together, scaled by
 * the second pass's factor, which recent jobs of the second wave measured;
 * all of it shared by the job's processes, but no less than its longest
 * test file, which one stream runs. A shard's cost is already a job's wall
 * seconds, learned or measured, and is not shared again (ADR-0356).
 *
 * @internal
 */
final readonly class StreamWall
{
    /** The second pass's factor where no run has measured one: every mutant is forked at each covering test. */
    public const float STANDARD_PASS_TWO = 1.0;

    private function __construct(private int $processes, private float $passTwo)
    {
    }

    /** The wall of a job of this many processes, its second pass's children scaled by this factor. */
    public static function of(int $processes, float $passTwo = self::STANDARD_PASS_TWO): self
    {
        return new self(max(1, $processes), max(0.0, $passTwo));
    }

    /** This wall, its second pass's children scaled by this factor, as a job measured it. */
    public function passingTwiceAt(float $passTwo): self
    {
        return self::of($this->processes, $passTwo);
    }

    /**
     * The wall seconds the plan expects a job to spend on a shard: its cost,
     * which a learned unit's and a measured first run's seconds give as a
     * job's wall seconds, whole or one part of the test files (ADR-0356).
     */
    public function ofShard(Shard $shard): Seconds
    {
        return $shard->cost();
    }

    /**
     * The wall seconds of a first pass: the parents' test files, of which
     * this one is the longest, and the forks at the ledger's killers.
     */
    public function first(float $files, float $longest, float $killers): float
    {
        return max(($files + $killers) / $this->processes, $longest);
    }

    /** The wall seconds of a second pass whose mutants' covering tests take these seconds together. */
    public function second(float $covering): float
    {
        return $covering * $this->passTwo / $this->processes;
    }

    /**
     * The wall seconds of the runs of mutants no stream judges (ADR-0117), each its own run of its covering
     * tests, taking these seconds together: shared by the job's processes, and scaled by no pass's factor.
     */
    public function alone(float $seconds): float
    {
        return $seconds / $this->processes;
    }

    /** The process seconds these wall seconds of a job hold: its processes' together. */
    public function worth(float $seconds): float
    {
        return $seconds * $this->processes;
    }
}
