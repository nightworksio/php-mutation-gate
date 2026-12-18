<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest;

use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Config\ChildCoverage;
use NightWorksIO\MutationGate\Core\OwnArchive;
use NightWorksIO\MutationGate\Core\Runner\CoverageFailure;
use NightWorksIO\MutationGate\Core\Runner\CoverageRun;
use NightWorksIO\MutationGate\Core\Runner\PcovReach;
use NightWorksIO\MutationGate\Core\Runner\Program;
use NightWorksIO\MutationGate\Core\Runner\Ran;

use function sprintf;

/**
 * Pest's run of the suite under coverage, into a directory with no earlier
 * run's map, JUnit log, timed tests or lines of a test's processes left
 * there, its tests' processes recording their lines where
 * `pest.childCoverage` counts them (ADR-0360).
 *
 * @internal
 */
final readonly class CoverageRunning
{
    private const string STALE_MAP = 'An earlier run left %s or its JUnit log, and the gate cannot remove them.';

    public function __construct(
        private Project $project,
        private Shell $shell,
        private ChildCoverage $counting = ChildCoverage::Off,
    ) {
    }

    /** A clean coverage run into a directory, or why it did not run. */
    public function into(CoverageRun $request, string $directory): Ran|CannotJudge
    {
        $map = sprintf('%s/%s', $directory, Invocation::MAP);

        $junit = sprintf('%s/%s', $directory, Invocation::JUNIT);

        if (! $this->project->without($map, $junit, sprintf('%s/%s', $directory, Invocation::TIMED))) {
            return CannotJudge::because(sprintf(self::STALE_MAP, $map));
        }

        $reach = PcovReach::under($this->project->root(), $this->project->vendor());
        $children = CountedChildren::beside(
            $directory,
            $this->counting,
            $reach,
            $this->project->prepended(),
            OwnArchive::running(),
        );

        if ($children instanceof CannotJudge) {
            return $children;
        }

        $command = Invocation::of($this->project)->coverage($request, $directory, $reach);
        $ran = $this->shell->run($children->onto($command));

        return $ran->succeeded() ? $ran : CoverageFailure::said(Program::Pest, $ran->output());
    }
}
