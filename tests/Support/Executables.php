<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Tests\Support;

use function chmod;
use function dirname;
use function explode;
use function file_put_contents;
use function getenv;
use function is_dir;
use function mkdir;
use function proc_close;
use function proc_open;

use RuntimeException;

use function sprintf;
use function str_starts_with;

/**
 * A shell script a test writes and then runs as a program, launched once
 * before the test runs it. macOS checks a new executable on its first launch,
 * which takes from a tenth of a second to over two seconds; every later
 * launch of the same file takes milliseconds, so a test that times a run of
 * it times the program and not that check.
 */
final class Executables
{
    /** What the launch before the test's own sets, so the script exits before it does anything. */
    public const string WARMING = 'MUTATION_GATE_TEST_WARMING';

    /** Write this script to the path, executable, and launch it once; the script's first line is its `#!`. */
    public static function ready(string $path, string $script): void
    {
        if (! str_starts_with($script, '#!')) {
            throw new RuntimeException(sprintf('The script for %s starts with no #! line.', $path));
        }

        [$interpreter, $body] = explode("\n", $script, 2) + [1 => ''];

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), recursive: true);
        }

        file_put_contents($path, sprintf('%s%s[ -n "${%s:-}" ] && exit 0%s%s', $interpreter, "\n", self::WARMING, "\n", $body));
        chmod($path, 0o755);
        self::launched($path);
    }

    private static function launched(string $path): void
    {
        $process = proc_open([$path], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, [...getenv(), self::WARMING => '1']);

        if ($process === false) {
            throw new RuntimeException(sprintf('%s could not be launched.', $path));
        }

        proc_close($process);
    }
}
