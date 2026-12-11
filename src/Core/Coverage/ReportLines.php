<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Coverage;

use function is_array;
use function is_int;

use NightWorksIO\MutationGate\Core\NotGiven;

/**
 * The lines in a report's coverage data: each file's executable lines, each
 * with the indices of the tests that ran it, or null where none could.
 *
 * @internal
 */
final readonly class ReportLines
{
    /**
     * Each file's lines; nothing where any file's are not lines.
     *
     * @return array<array-key, array<int, array<int, int>|null>>|NotGiven
     */
    public static function of(mixed $lines): array|NotGiven
    {
        $read = [];

        foreach (is_array($lines) ? $lines : [] as $file => $fileLines) {
            $fileRead = self::fileLines($fileLines);

            if ($fileRead instanceof NotGiven) {
                return $fileRead;
            }

            $read[$file] = $fileRead;
        }

        return is_array($lines) ? $read : NotGiven::value();
    }

    /**
     * A file's lines, each executable one with the indices of the tests that ran it, or none.
     *
     * @return array<int, array<int, int>|null>|NotGiven
     */
    private static function fileLines(mixed $lines): array|NotGiven
    {
        $read = [];

        foreach (is_array($lines) ? $lines : [] as $line => $tests) {
            if (! is_int($line) || $tests !== null && !self::isIndexList($tests)) {
                return NotGiven::value();
            }

            $read[$line] = $tests;
        }

        return is_array($lines) ? $read : NotGiven::value();
    }

    /** @phpstan-assert-if-true array<int, int> $indices */
    private static function isIndexList(mixed $indices): bool
    {
        foreach (is_array($indices) ? $indices : [] as $at => $index) {
            if (! is_int($at) || ! is_int($index)) {
                return false;
            }
        }

        return is_array($indices);
    }
}
