<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest;

use function array_any;
use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_values;

use Closure;

use function file_put_contents;
use function function_exists;
use function getenv;
use function getmypid;
use function hrtime;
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
     * its own coverage, records the lines it runs where pcov is on, and
     * writes them with the test to this directory once every other shutdown
     * function ran. Whether it records.
     */
    public static function recording(string $into): bool
    {
        return self::recordingThrough(
            $into,
            getenv(self::TEST),
            self::arguments(),
            self::driver(...),
            register_shutdown_function(...),
        );
    }

    /**
     * What recording() does, with the process's arguments, the driver it
     * starts, which answers what collects the lines or false where none is
     * on, and how it runs a function once the process ends, given: the first
     * recording of a process starts the driver, and each one after only adds
     * its directory.
     *
     * @param list<string>                 $arguments
     * @param Closure(): (Closure(): array<mixed>|false) $driver
     * @param Closure(Closure(): void): mixed $atEnd
     */
    public static function recordingThrough(
        string $into,
        string|false $test,
        array $arguments,
        Closure $driver,
        Closure $atEnd,
    ): bool {
        if (! is_string($test) || $test === '' || self::measures($arguments)) {
            return false;
        }

        return self::joined($into, $test) || self::started($driver, $atEnd);
    }

    /** The file this class is read from, which the script loads by path. */
    public static function file(): string
    {
        return __FILE__;
    }

    /** Forgets the recordings this process started, so the next one starts the driver again. */
    public static function forget(): void
    {
        self::$writing = [];
    }

    /**
     * pcov started where it is on: what collects the lines it records; false
     * where it is off.
     *
     * @return (Closure(): array<mixed>)|false
     */
    public static function driver(): Closure|false
    {
        return self::driverOf(
            function_exists('pcov\start') ? ini_get('pcov.enabled') : false,
            self::pcovStarted(...),
        );
    }

    /**
     * The driver started where `pcov.enabled` is on, as this says it is: what
     * collects the lines it records; false where it is off.
     *
     * @param Closure(): (Closure(): array<mixed>) $started
     *
     * @return (Closure(): array<mixed>)|false
     */
    public static function driverOf(string|false $enabled, Closure $started): Closure|false
    {
        return $enabled === '1' ? $started() : false;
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
        [$pid, $at] = [getmypid(), hrtime(as_number: true)];
        $part = sprintf(self::PART, $into, $pid, $at);

        if ($ran !== [] && is_string($json) && file_put_contents($part, $json) !== false) {
            rename($part, sprintf(self::WHOLE, $into, $pid, $at));
        }
    }

    /** @return Closure(): array<mixed> what collects the lines pcov records from here */
    private static function pcovStarted(): Closure
    {
        start();

        return collect(...);
    }

    /** Adds this directory to the process's recordings; whether one had already started the driver. */
    private static function joined(string $into, string $test): bool
    {
        $joined = self::$writing !== [];
        self::$writing[$into] = $test;

        return $joined;
    }

    /**
     * Starts the driver and puts writing its lines off to the end; whether one was on.
     *
     * @param Closure(): (Closure(): array<mixed>|false) $driver
     * @param Closure(Closure(): void): mixed $atEnd
     */
    private static function started(Closure $driver, Closure $atEnd): bool
    {
        $collect = $driver();

        if ($collect === false) {
            self::$writing = [];

            return false;
        }

        $atEnd(static function () use ($atEnd, $collect): void {
            $atEnd(static fn() => self::writtenEach($collect()));
        });

        return true;
    }

    /** @param array<mixed> $coverage */
    private static function writtenEach(array $coverage): void
    {
        foreach (self::$writing as $into => $test) {
            self::written($into, $test, $coverage);
        }
    }

    /**
     * The arguments this process was started with.
     *
     * @return list<string>
     */
    private static function arguments(): array
    {
        $given = array_key_exists('argv', $_SERVER) ? $_SERVER['argv'] : [];

        return is_array($given) ? array_values(array_filter($given, is_string(...))) : [];
    }

    /**
     * Whether these arguments have the process measure its own coverage.
     *
     * @param list<string> $arguments
     */
    private static function measures(array $arguments): bool
    {
        return array_any($arguments, static fn(string $argument): bool => str_starts_with($argument, self::MEASURING));
    }
}
