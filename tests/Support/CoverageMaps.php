<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Tests\Support;

use function array_fill_keys;
use function array_map;
use function file_put_contents;

use NightWorksIO\MutationGate\Adapter\Pest\CoverageFile;
use NightWorksIO\MutationGate\Core\CannotJudge;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;
use SebastianBergmann\CodeCoverage\Exception as CoverageFailure;
use SebastianBergmann\CodeCoverage\Serialization\Serializer;
use SebastianBergmann\CodeCoverage\Serialization\Unserializer;

use function serialize;
use function sprintf;

/**
 * Coverage maps written as `--coverage-php` writes them, in the installed php-code-coverage's serialization format,
 * and loaded as Pest's process loads them.
 */
final readonly class CoverageMaps
{
    /**
     * @param non-empty-string                                               $file      where the map is written
     * @param array<non-empty-string, array<positive-int, list<int<0, max>>|null>> $lines each line's tests, by
     *                                                                          index; null for a line that is not
     *                                                                          executable
     * @param list<non-empty-string>                                         $tests     every test, by index
     * @param array<non-empty-string, float>                                 $durations each test's seconds
     */
    public static function write(string $file, string $basePath, array $lines, array $tests, array $durations): void
    {
        $data = new ProcessedCodeCoverageData();
        $data->setTestIds($tests);
        $covered = [];

        foreach ($lines as $path => $byLine) {
            $covered[$path] = [];

            foreach ($byLine as $line => $indexes) {
                $covered[$path][$line] = $indexes === null ? null : array_fill_keys($indexes, 1);
            }
        }

        $data->setLineCoverage($covered);
        $coverage = [
            'buildInformation' => [
                'timestamp' => 'Wed Sep 30 0:00:00 UTC 2026',
                'runtime' => ['name' => 'PHP', 'version' => PHP_VERSION, 'vendorUrl' => 'https://www.php.net/'],
                'phpCodeCoverage' => [
                    'version' => '14.3.5',
                    'serializationFormat' => Serializer::SERIALIZATION_FORMAT,
                    'driverInformation' => ['name' => 'PCOV', 'version' => '1.0.12'],
                ],
            ],
            'basePath' => $basePath,
            'codeCoverage' => $data,
            'testResults' => array_map(
                static fn(float $time): array => ['size' => 'unknown', 'status' => 'success', 'time' => $time],
                $durations,
            ),
        ];

        file_put_contents($file, sprintf(
            "<?php // phpunit/php-code-coverage serialization format %d\n"
            . "return \\unserialize(<<<'END_OF_COVERAGE_SERIALIZATION'\n%s\nEND_OF_COVERAGE_SERIALIZATION\n);",
            Serializer::SERIALIZATION_FORMAT,
            serialize($coverage),
        ));
    }

    /**
     * A map as Pest's process loads one, through the installed php-code-coverage; why not where it reads none.
     *
     * @param non-empty-string $file
     */
    public static function loaded(string $file): CoverageFile|CannotJudge
    {
        try {
            return CoverageFile::loaded(new Unserializer()->unserialize($file));
        } catch (CoverageFailure $failure) {
            return CannotJudge::because($failure->getMessage());
        }
    }
}
