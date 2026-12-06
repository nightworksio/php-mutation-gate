<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Pruning;

use function array_values;
use function count;

use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Mutant\RunnerMutatorName;

/**
 * The mutators a run leaves out of the files whose content is unchanged
 * since their newest full result (ADR-0025): the runner
 * makes no mutant of those mutators in those files, and the gate carries
 * their last results instead. It also names, by the runner's native id, each
 * mutant an earlier run that did not reach its end already judged, which the
 * runner makes no run of, as the gate carries that run's verdict (ADR-0343).
 */
final readonly class Pruned
{
    /** @param list<string> $settled */
    private function __construct(private MutatorNames $mutators, private Paths $files, private array $settled = [])
    {
    }

    /** Nothing pruned: every mutator runs on every file. */
    public static function none(): self
    {
        return new self(MutatorNames::none(), Paths::none());
    }

    public static function of(MutatorNames $mutators, Paths $files): self
    {
        return new self($mutators, $files);
    }

    /** Whether the run leaves out this mutator's mutants of this file. */
    public function leavesOut(Path $file, RunnerMutatorName $mutator): bool
    {
        return $this->files->has($file) && $this->mutators->has($mutator);
    }

    /** These, also leaving out the mutants of these native ids, which an earlier run already judged. */
    public function settling(string ...$natives): self
    {
        return new self($this->mutators, $this->files, [...$this->settled, ...array_values($natives)]);
    }

    /** @return list<string> the native ids of the mutants an earlier run already judged; none where none is */
    public function settled(): array
    {
        return $this->settled;
    }

    /** Whether it prunes any mutator at all. */
    public function isNone(): bool
    {
        return count($this->mutators) === 0 || count($this->files) === 0;
    }

    public function mutators(): MutatorNames
    {
        return $this->mutators;
    }

    public function files(): Paths
    {
        return $this->files;
    }
}
