<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Coverage;

use function array_flip;
use function array_key_exists;
use function get_mangled_object_vars;
use function is_array;
use function is_bool;
use function is_int;
use function is_object;
use function is_string;
use function ksort;

use NightWorksIO\MutationGate\Core\NotGiven;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;

use function sprintf;

/**
 * A report's coverage data, an object php-code-coverage serialized and the
 * gate read with no class allowed: its tests and lines, read from its
 * private properties as its testIds() and lineCoverage() answer them, in
 * every serialization format the gate reads.
 *
 * @internal
 */
final readonly class ReportData
{
    /** The class of the report's coverage data. */
    private const string DATA = ProcessedCodeCoverageData::class;

    /** What PHP names the class of an object whose class it was not allowed to make. */
    private const string INCOMPLETE = '__PHP_Incomplete_Class_Name';

    /** How PHP names a private property of the coverage data's class among its members. */
    private const string PRIVATE = "\0%s\0%s";

    /**
     * @param array<int, string>                                 $ids   each test's id, by its index
     * @param array<array-key, array<int, array<int, int>|null>> $lines each file's lines, with the tests that ran each
     */
    private function __construct(private array $ids, private array $lines)
    {
    }

    /** The coverage data an object holds, or nothing where it is not php-code-coverage's. */
    public static function of(mixed $data): self|NotGiven
    {
        $properties = is_object($data) ? get_mangled_object_vars($data) : [];
        $indices = self::member($properties, self::property('testIdToIndex'));
        $lines = ReportLines::of(self::member($properties, self::property('lineCoverage')));
        $sorted = self::member($properties, self::property('lineCoverageSorted'));
        $isData = self::member($properties, self::INCOMPLETE) === self::DATA;

        if (! $isData || ! self::isIndices($indices) || $lines instanceof NotGiven || ! is_bool($sorted)) {
            return NotGiven::value();
        }

        if (! $sorted) {
            ksort($lines);
        }

        return new self(array_flip($indices), $lines);
    }

    /** @return array<int, string> each test's id, by its index */
    public function ids(): array
    {
        return $this->ids;
    }

    /** @return array<array-key, array<int, array<int, int>|null>> each file's lines, with the tests that ran each */
    public function lines(): array
    {
        return $this->lines;
    }

    /**
     * A member of the coverage data, by the name PHP gives it, or null where it has none.
     *
     * @param array<mixed> $properties
     */
    private static function member(array $properties, string $name): mixed
    {
        return array_key_exists($name, $properties) ? $properties[$name] : null;
    }

    /** The name PHP gives a private property of the coverage data's class among its members. */
    private static function property(string $name): string
    {
        return sprintf(self::PRIVATE, self::DATA, $name);
    }

    /** @phpstan-assert-if-true array<string, int> $indices */
    private static function isIndices(mixed $indices): bool
    {
        foreach (is_array($indices) ? $indices : [] as $test => $index) {
            if (! is_string($test) || ! is_int($index)) {
                return false;
            }
        }

        return is_array($indices);
    }
}
