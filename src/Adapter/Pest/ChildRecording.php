<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest;

use function array_any;
use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_values;

use Closure;

use function extension_loaded;
use function file_put_contents;
use function function_exists;
use function getenv;
use function getmypid;
use function hrtime;
use function in_array;
use function ini_get;
use function is_array;
use function is_string;
use function json_encode;
use function pcov\collect;
use function pcov\start;
use function register_shutdown_function;
use function rename;
use function sprintf;
use function str_starts_with;
use function xdebug_get_code_coverage;
use function xdebug_info;
use function xdebug_start_code_coverage;

/**
 * The recording a PHP process a coverage run's test started makes of the
 * lines it runs, as that test's (ADR-0360). The script CountedChildren
 * prepends loads this file alone, by path, before any autoloader, so it
 * names no other class of the gate. A process that more than one script
 * starts recording in, as where a gate measures a test that measures
 * children itself, collects its lines once and writes them to each
 * recording's directory: a driver hands its lines to the first collection
 * that ends the process alone.
 *
 * @internal
 */
final class ChildRecording
{
    /** The variable a process of the run names its running test in, to every process the test starts. */
    public const string TEST = 'LINES_RUN_FOR_TEST';

    /** The option a test runner measures its own coverage by. */
    private const string MEASURING = '--coverage';

    /** The name of a process's file of lines, before it is whole. */
    private const string PART = '%s/%d-%d.json.part';

    private const string WHOLE = '%s/%d-%d.json';

    /** @var array<string, string> the test each recording in this process records as, by the directory it writes to */
    private static array $writing = [];

    /**
     * Where a test of the run started this process and it does not measure
     * its own coverage, records the lines it runs, by pcov, or by Xdebug
     * where its coverage mode is on, and writes them with the test to this
     * directory once every other shutdown function ran.
     */
    public static function recording(string $into): void
    {
        $test = getenv(self::TEST);

        if (! is_string($test) || $test === '' || self::measuresItself()) {
            return;
        }

        $started = self::$writing !== [];
        self::$writing[$into] = $test;

        if ($started) {
            return;
        }

        if (self::pcovStarted()) {
            self::writtenAtEnd(collect(...));

            return;
        }

        if (self::xdebugStarted()) {
            self::writtenAtEnd(xdebug_get_code_coverage(...));
        }
    }

    /**
     * Writes the lines a process ran, as the test's that started it, whole
     * or not at all; nothing where it ran none.
     *
     * @param array<mixed> $coverage each file's lines, each 1 where it ran, as the driver collects them
     */
    public static function written(string $into, string $test, array $coverage): void
    {
        $ran = [];

        foreach ($coverage as $file => $lines) {
            $executed = is_array($lines)
                ? array_keys(array_filter($lines, static fn(mixed $hit): bool => $hit === 1))
                : [];
            $ran += $executed === [] ? [] : [$file => $executed];
        }

        $json = json_encode(['test' => $test, 'lines' => $ran]);
        [$pid, $at] = [(int) getmypid(), hrtime(as_number: true)];
        $part = sprintf(self::PART, $into, $pid, $at);

        if ($ran !== [] && is_string($json) && file_put_contents($part, $json) !== false) {
            rename($part, sprintf(self::WHOLE, $into, $pid, $at));
        }
    }

    /** @param Closure(): array<mixed> $collect */
    private static function writtenAtEnd(Closure $collect): void
    {
        register_shutdown_function(static function () use ($collect): void {
            register_shutdown_function(static function () use ($collect): void {
                $coverage = $collect();

                foreach (self::$writing as $into => $test) {
                    self::written($into, $test, $coverage);
                }
            });
        });
    }

    /** Whether the process was started with an option that measures its own coverage. */
    private static function measuresItself(): bool
    {
        $given = array_key_exists('argv', $_SERVER) ? $_SERVER['argv'] : [];
        $arguments = is_array($given) ? array_values(array_filter($given, is_string(...))) : [];
        return array_any($arguments, fn(string $argument): bool => str_starts_with($argument, self::MEASURING));
    }

    private static function pcovStarted(): bool
    {
        $on = function_exists('pcov\start') && ini_get('pcov.enabled') === '1';

        if ($on) {
            start();
        }

        return $on;
    }

    private static function xdebugStarted(): bool
    {
        $modes = extension_loaded('xdebug') ? xdebug_info('mode') : [];
        $on = is_array($modes) && in_array('coverage', $modes, strict: true);

        if ($on) {
            xdebug_start_code_coverage();
        }

        return $on;
    }
}
