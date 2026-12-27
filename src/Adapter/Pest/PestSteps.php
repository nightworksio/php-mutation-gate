<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest;

use NightWorksIO\MutationGate\Core\Config\ChildCoverage;
use NightWorksIO\MutationGate\Core\Config\ChildProcesses;
use NightWorksIO\MutationGate\Core\Config\Duplicates;
use NightWorksIO\MutationGate\Core\Config\LongFilter;
use NightWorksIO\MutationGate\Core\Config\NarrowedKillTrust;
use NightWorksIO\MutationGate\Core\Config\Preloaded;
use NightWorksIO\MutationGate\Core\Config\Toggle;
use NightWorksIO\MutationGate\Core\Config\Toggles;

/**
 * Which steps a patched run takes: those `pest.trials`, `pest.valueReaders` and `pest.narrow` turn on or off, what
 * a narrowed kill needs before it counts, what a run selects where its filter cannot be passed, whether
 * mutants that are one program are judged once, whether a shard's chunks keep their mutants' workers, what
 * becomes of a mutant whose file its own run loaded first, and whether the PHP processes a mutant's tests start
 * run it too, and whether the lines those processes run are their test's in a coverage run (ADR-0023, ADR-0137,
 * ADR-0138, ADR-0142, ADR-0148, ADR-0150, ADR-0360).
 *
 * @internal
 */
final readonly class PestSteps
{
    /** @param list<string> $pcovKept */
    private function __construct(
        private Toggles $toggles,
        private NarrowedKillTrust $narrowedKills,
        private LongFilter $longFilter,
        private Duplicates $duplicates,
        private bool $bootChunks = false,
        private Preloaded $preloaded = Preloaded::Fresh,
        private ChildProcesses $childProcesses = ChildProcesses::Serve,
        private array $pcovKept = [],
        private ChildCoverage $childCoverage = ChildCoverage::Off,
    ) {
    }

    public static function standard(): self
    {
        return new self(Toggles::none(), NarrowedKillTrust::Vouch, LongFilter::DEFAULT, Duplicates::JudgeOnce);
    }

    /** @param list<string> $pcovKept */
    public static function of(
        Toggles $toggles,
        NarrowedKillTrust $narrowedKills,
        LongFilter $longFilter,
        Duplicates $duplicates,
        bool $bootChunks = false,
        Preloaded $preloaded = Preloaded::Fresh,
        ChildProcesses $childProcesses = ChildProcesses::Serve,
        array $pcovKept = [],
        ChildCoverage $childCoverage = ChildCoverage::Off,
    ): self {
        return new self(
            $toggles,
            $narrowedKills,
            $longFilter,
            $duplicates,
            $bootChunks,
            $preloaded,
            $childProcesses,
            $pcovKept,
            $childCoverage,
        );
    }

    /**
     * The globs of the files whose tests keep pcov as PHP is configured where
     * `pest.pcovOff` turns it off, as `pest.pcovKept` lists them (ADR-0185).
     *
     * @return list<string>
     */
    public function pcovKept(): array
    {
        return $this->pcovKept;
    }

    /** Whether the PHP processes a mutant's tests start run it too, as `pest.childProcesses` says (ADR-0150). */
    public function childProcesses(): ChildProcesses
    {
        return $this->childProcesses;
    }

    /** Whether the lines a test's PHP processes run are the test's in a coverage run, as `pest.childCoverage` says. */
    public function childCoverage(): ChildCoverage
    {
        return $this->childCoverage;
    }

    /** What becomes of a mutant whose file its own run loaded first, as `pest.preloaded` says (ADR-0148). */
    public function preloaded(): Preloaded
    {
        return $this->preloaded;
    }

    /** Whether a shard's chunks keep their mutants' warm workers for the next chunk, as `pest.bootChunks` says. */
    public function bootsChunks(): bool
    {
        return $this->bootChunks;
    }

    /** Whether mutants that are one program are judged once (ADR-0137). */
    public function duplicates(): Duplicates
    {
        return $this->duplicates;
    }

    public function on(Toggle $toggle): bool
    {
        return $this->toggles->on($toggle);
    }

    public function narrowedKills(): NarrowedKillTrust
    {
        return $this->narrowedKills;
    }

    public function longFilter(): LongFilter
    {
        return $this->longFilter;
    }
}
