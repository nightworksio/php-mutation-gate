<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Coverage;

use function array_combine;
use function array_flip;
use function array_intersect_key;
use function array_key_exists;
use function array_keys;
use function array_unique;
use function array_values;
use function usort;

/**
 * The lines the PHP processes a coverage run's tests started ran, each
 * process's as the test's that started it, merged test by test (ADR-0360).
 *
 * @internal
 */
final readonly class ChildLines
{
    /**
     * @param array<string, array<string, array<int, int>>> $lines each line run, by the file's path on disk,
     *                                                            by test
     */
    private function __construct(private array $lines)
    {
    }

    public static function none(): self
    {
        return new self([]);
    }

    /** These, and the lines a process a test started ran in a file. */
    public function ran(string $test, string $path, int ...$lines): self
    {
        $byTest = $this->lines;
        $files = array_key_exists($test, $byTest) ? $byTest[$test] : [];
        $files[$path] = (array_key_exists($path, $files) ? $files[$path] : []) + array_combine($lines, $lines);
        $byTest[$test] = $files;

        return new self($byTest);
    }

    /**
     * A report's executable lines, each also run by every test whose
     * processes ran it: only a line the report holds as executable, only a
     * test its list names, each line's tests in the order the list names
     * them.
     *
     * @param  array<int, string>                   $ids   each test's id, by its index, in the report's order
     * @param  array<string, array<int, list<int>>> $lines the indices of the tests on each executable line
     * @return array<string, array<int, list<int>>>
     */
    public function onto(array $ids, array $lines): array
    {
        $indexOf = array_flip($ids);
        $place = array_flip(array_keys($ids));

        foreach (array_intersect_key($this->lines, $indexOf) as $test => $files) {
            $lines = $this->adding($indexOf[$test], $place, $files, $lines);
        }

        return $lines;
    }

    /**
     * @param  array<int, int>                      $place each test's place in the list, by its index
     * @param  array<string, array<int, int>>       $files the lines a test's processes ran, by file
     * @param  array<string, array<int, list<int>>> $lines
     * @return array<string, array<int, list<int>>>
     */
    private function adding(int $index, array $place, array $files, array $lines): array
    {
        foreach (array_intersect_key($files, $lines) as $file => $ran) {
            foreach (array_keys(array_intersect_key($lines[$file], $ran)) as $line) {
                $lines[$file][$line] = $this->placed([...$lines[$file][$line], $index], $place);
            }
        }

        return $lines;
    }

    /**
     * @param  list<int>       $indices
     * @param  array<int, int> $place
     * @return list<int>       each index once, in its place's order
     */
    private function placed(array $indices, array $place): array
    {
        $unique = array_values(array_unique($indices));
        usort($unique, static fn(int $one, int $other): int => $place[$one] <=> $place[$other]);

        return $unique;
    }
}
