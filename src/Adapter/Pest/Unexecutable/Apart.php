<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Unexecutable;

use Closure;

use function count;

use NightWorksIO\MutationGate\Adapter\Pest\Command;
use NightWorksIO\MutationGate\Adapter\Pest\Project;
use NightWorksIO\MutationGate\Adapter\Pest\Shell;
use NightWorksIO\MutationGate\Core\Runner\Ran;
use NightWorksIO\MutationGate\Core\Runner\WorkerSlots;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Time\Unlimited;

/**
 * Sets of tests run on their own side by side, and each that failed while
 * others ran beside it run again with none beside it: two sets that share a
 * fixture, a port or a file fail beside each other and pass apart, and tests
 * that pass apart do pass on their own (ADR-0008).
 *
 * @internal
 */
final readonly class Apart
{
    /** @param Closure(): (Seconds|Unlimited) $left the time the run has left to start a run in */
    public function __construct(
        private Project $project,
        private Shell $shell,
        private WorkerSlots $slots,
        private Closure $left,
    ) {
    }

    /**
     * How each command ended, by its position: side by side, then again
     * alone where it failed beside another, its log removed first. A command
     * that never started, the first time or again, has no end.
     *
     * @param  list<Command>   $commands
     * @param  list<string>    $logs     the JUnit log each command writes, by its position
     * @return array<int, Ran>
     */
    public function ends(array $commands, array $logs): array
    {
        $ends = $this->beside(...$commands);

        if (count($commands) < 2) {
            return $ends;
        }

        foreach ($ends as $position => $ran) {
            if ($ran->succeeded() || $ran->wasStopped()) {
                continue;
            }

            $this->project->without($logs[$position]);
            $again = $this->beside($commands[$position]);
            unset($ends[$position]);
            $ends += $again === [] ? [] : [$position => $again[0]];
        }

        return $ends;
    }

    /** @return list<Ran> */
    private function beside(Command ...$commands): array
    {
        return $commands === [] ? [] : [...$this->shell->sideBySide($this->slots, ($this->left)(), ...$commands)];
    }
}
