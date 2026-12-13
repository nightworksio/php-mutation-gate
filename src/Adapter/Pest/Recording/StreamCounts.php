<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Recording;

use function array_key_exists;
use function array_sum;
use function implode;

use NightWorksIO\MutationGate\Core\Verdict\Warning;
use NightWorksIO\MutationGate\Core\Verdict\Warnings;

use function sprintf;

/**
 * What a run's split streams counted beside their verdicts: how many forks
 * read their state in parent and child and how many of those found it alike
 * (H5), and how many mutants they left for runs of their own, by cause
 * (ADR-0355).
 *
 * @internal
 */
final readonly class StreamCounts
{
    /** What a run that counts its forks' states says of them (H5). */
    private const string FORK_STATES = <<<'SAID'
        Split streams read the state %d forks left in parent and child;
        %d of them found it alike, so the fork changed nothing the call returned or held (outbreak.forkStates).
        SAID;

    /** What a run notes of the mutants its split streams left for runs of their own (ADR-0355). */
    private const string OWN_RUNS = 'Split streams left %d mutants for runs of their own: %s.';

    /** How a note counts the mutants one cause left. */
    private const string OWN_RUN_CAUSE = '%d because %s';

    /** @param array<string, int> $ownRuns how many mutants the streams left for runs of their own, by cause */
    private function __construct(private int $forks, private int $alike, private array $ownRuns)
    {
    }

    public static function none(): self
    {
        return new self(0, 0, []);
    }

    /** These counts, with this many forks that read their state, and this many of those alike. */
    public function withForkStates(int $forks, int $alike): self
    {
        return new self($forks, $alike, $this->ownRuns);
    }

    /** These counts, with this many more mutants left for runs of their own for this cause. */
    public function withOwnRuns(string $cause, int $count): self
    {
        $ownRuns = $this->ownRuns;
        $ownRuns[$cause] = array_key_exists($cause, $ownRuns) ? $ownRuns[$cause] + $count : $count;

        return new self($this->forks, $this->alike, $ownRuns);
    }

    public function forks(): int
    {
        return $this->forks;
    }

    public function alike(): int
    {
        return $this->alike;
    }

    /** @return array<string, int> how many mutants the streams left for runs of their own, by cause */
    public function ownRuns(): array
    {
        return $this->ownRuns;
    }

    /**
     * What a run's result says of these counts: a warning of the forks'
     * states where any fork read them, and a note of the mutants left for
     * runs of their own where the streams left any.
     */
    public function warnings(): Warnings
    {
        $warnings = [];

        if ($this->forks > 0) {
            $warnings[] = Warning::that(sprintf(self::FORK_STATES, $this->forks, $this->alike));
        }

        if ($this->ownRuns !== []) {
            $warnings[] = Warning::noting(sprintf(self::OWN_RUNS, array_sum($this->ownRuns), $this->causesSaid()));
        }

        return Warnings::of(...$warnings);
    }

    private function causesSaid(): string
    {
        $said = [];

        foreach ($this->ownRuns as $cause => $count) {
            $known = OwnRunCause::tryFrom($cause);
            $said[] = sprintf(self::OWN_RUN_CAUSE, $count, $known instanceof OwnRunCause ? $known->said() : $cause);
        }

        return implode('; ', $said);
    }
}
