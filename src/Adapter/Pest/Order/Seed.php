<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Order;

use function basename;

use Closure;

use function copy;
use function file_put_contents;
use function is_dir;
use function is_file;
use function json_encode;
use function mkdir;

use NightWorksIO\MutationGate\Adapter\Pest\Recording\RecordLine;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;

use function sprintf;

use stdClass;

/**
 * One mutant's order, as the PHPUnit test run history Pest reads under
 * `--order-by=duration-ascending,defects`: its likely killers as defects,
 * the first ahead of the rest, and every covering test's time, so the rest
 * run fastest first. PHPUnit weighs an error above a failure and every other status the
 * same as none, so two tiers are all a history can say. It orders by file,
 * so a file with a likely killer runs first, that test first within it.
 *
 * @internal
 */
final readonly class Seed
{
    /** Pest's name for the history in a cache directory. */
    public const string HISTORY = 'test-run-history';

    /** The status PHPUnit runs first: an error. */
    private const int FIRST = 8;

    /** The status it runs next: a failure. */
    private const int NEXT = 7;

    /** Where one process that reads a mutant's order keeps its own copy of it, in that order's directory. */
    private const string RUN = '%s/run-%d';

    /**
     * A copy of a mutant's order for the process with this id, which PHPUnit
     * may write its history over, so the order stays as it was written for
     * a replay of the run to read (see PrefixReplays); none where it cannot
     * be copied.
     */
    public static function copiedFor(string $seed, int $run): string|NotGiven
    {
        $copy = sprintf(self::RUN, $seed, $run);
        $history = sprintf('%s/%s', $seed, self::HISTORY);

        if (! is_file($history)) {
            return NotGiven::value();
        }

        $made = is_dir($copy) || mkdir($copy);

        return $made && copy($history, sprintf('%s/%s', $copy, self::HISTORY)) ? $copy : NotGiven::value();
    }

    /** Where a mutant's order is kept in an order directory, by the mutated copy Pest serves it from. */
    public static function directoryOf(string $directory, string $mutated): string
    {
        return sprintf('%s/%s', $directory, basename($mutated));
    }

    /**
     * Writes a mutant's order where its own process reads it, from the tests that cover it.
     *
     * @param Closure(TestId): float $secondsOf each covering test's time
     */
    public static function write(
        string $seed,
        string $version,
        TestIds $killers,
        TestIds $covering,
        Closure $secondsOf,
    ): void {
        if (! is_dir($seed)) {
            mkdir($seed, recursive: true);
        }

        $history = self::history($version, $killers, $covering, $secondsOf);
        file_put_contents(sprintf('%s/%s', $seed, self::HISTORY), $history);
    }

    /**
     * A mutant's order as the history Pest reads: its likely killers as defects, the first ahead of the rest, and each
     * covering test's time.
     *
     * @param Closure(TestId): float $secondsOf each covering test's time
     */
    public static function history(string $version, TestIds $killers, TestIds $covering, Closure $secondsOf): string
    {
        $defects = [];
        $times = [];

        foreach ($killers as $killer) {
            $defects[HistoryId::of($killer->value())] = $defects === [] ? self::FIRST : self::NEXT;
        }

        foreach ($covering as $test) {
            $times[HistoryId::of($test->value())] = $secondsOf($test);
        }

        $history = [
            'version' => sprintf('pest_%s', $version),
            'defects' => $defects === [] ? new stdClass() : $defects,
            'times' => $times === [] ? new stdClass() : $times,
        ];

        return (string) json_encode($history, RecordLine::FLAGS);
    }
}
