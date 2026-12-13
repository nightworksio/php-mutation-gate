<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Split;

use function file_put_contents;
use function is_string;

use NightWorksIO\MutationGate\Adapter\Pest\Recording\RecordLine;

/**
 * The lines that tell the gate what a run's streams counted: how many forks
 * read their state in parent and child and how many of those found it alike
 * (H5), and how many mutants they left for runs of their own, by cause
 * (ADR-0355).
 *
 * @internal
 */
final readonly class CountsLine
{
    /**
     * The lines written to the run's results the gate names, where the
     * streams counted anything and it names a file.
     */
    public static function writtenFor(StreamVerdicts $verdicts, string|false $results): void
    {
        $lines = RecordLine::counts($verdicts->counts());

        if ($lines !== '' && is_string($results) && $results !== '') {
            file_put_contents($results, $lines, FILE_APPEND | LOCK_EX);
        }
    }
}
