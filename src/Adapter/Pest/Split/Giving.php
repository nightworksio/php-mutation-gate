<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Split;

use function array_diff_key;

use Pest\Mutate\MutationTest;

/**
 * The results the streams' verdicts give a run's mutants: each written as
 * it is given, a mutant settled before the second pass given once, and the
 * run's results told what the streams left and counted once every mutant
 * has its result (ADR-0117, ADR-0194).
 *
 * @internal
 */
final readonly class Giving
{
    /**
     * @param array<string, MutationTest> $byId     the run's mutants, by their ids
     * @param array<string, list<string>> $covering the covering tests the shard judges each mutant by
     */
    public function __construct(private array $byId, private array $covering)
    {
    }

    /**
     * Gives each of these mutants its result, as the verdicts so far judged it.
     *
     * @param array<string, MutationTest> $mutants
     */
    public function to(StreamVerdicts $verdicts, array $mutants): void
    {
        foreach ($mutants as $test) {
            $verdicts->give($test->mutation->id, $test, $this->covering[$test->mutation->id]);
        }
    }

    /**
     * Gives every mutant not settled before its result, then tells the run's
     * results how many mutants are left to their own runs, within this
     * bound, and how the forks' states compared.
     *
     * @param array<string, MutationTest> $settled the mutants given their result before the second pass
     */
    public function ended(StreamVerdicts $verdicts, array $settled, string|false $results, float $bound): void
    {
        $this->to($verdicts, array_diff_key($this->byId, $settled));
        StreamPasses::ownRunsStarted($results, OwnRuns::leftBy($this->byId), $bound);
        ForkStatesLine::writtenFor($verdicts, $results);
    }
}
