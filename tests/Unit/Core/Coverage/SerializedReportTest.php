<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Coverage\SerializedReport;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;

// A report as php-code-coverage's serializer writes it in a serialization format, its coverage data an object of
// php-code-coverage's class with that format's private properties, each part valid until a case changes it.
/** @param array<string, mixed> $changes */
$report = static function (int $format = 4, array $changes = []): string {
    $class = ProcessedCodeCoverageData::class;
    $parts = [...[
        'build' => [
            'timestamp' => 'Sun Nov 8',
            'runtime' => ['name' => 'PHP', 'version' => '8.5.7', 'vendorUrl' => 'u'],
            'phpCodeCoverage' => [
                'version' => '14.6.0',
                'serializationFormat' => $format,
                'driverInformation' => ['name' => 'PCOV', 'version' => '1.0.12'],
            ],
        ],
        'base' => '/project/src/',
        'lines' => ['Zed.php' => [3 => [7, 0], 4 => null], 'Ann.php' => [1 => [], 2 => [0]]],
        'ids' => ['T\B::b' => 7, 'T\A::a' => 0],
        'sorted' => false,
        'results' => ['T\A::a' => ['size' => 'small', 'time' => 0.25], 'T\C::c' => ['time' => 2]],
    ], ...$changes];
    $named = $changes['class'] ?? $class;
    $named = is_string($named) ? $named : $class;
    $properties = [
        'lineCoverage' => $parts['lines'],
        'testIdToIndex' => $parts['ids'],
        'nextTestIndex' => 8,
        'functionCoverage' => [],
        ...($format >= 4 ? ['filesSeededFromStaticAnalysis' => []] : []),
        ...($format >= 5 ? ['codeUnitsSeededFromStaticAnalysis' => []] : []),
        'collectsHitCounts' => false,
        'lineCoverageSorted' => $parts['sorted'],
        'functionCoverageSorted' => true,
    ];
    $members = '';

    foreach ($properties as $name => $value) {
        $members = sprintf('%s%s%s', $members, serialize(sprintf("\0%s\0%s", $class, $name)), serialize($value));
    }

    $data = sprintf('O:%d:"%s":%d:{%s}', strlen($named), $named, count($properties), $members);
    $top = serialize(['buildInformation' => $parts['build'], 'basePath' => $parts['base'], 'codeCoverage' => null, 'testResults' => $parts['results']]);

    return sprintf(
        "<?php // phpunit/php-code-coverage serialization format %d\nreturn \\unserialize(<<<'END_OF_COVERAGE_SERIALIZATION'\n%s\nEND_OF_COVERAGE_SERIALIZATION\n);\n",
        $format,
        str_replace('s:12:"codeCoverage";N;', sprintf('s:12:"codeCoverage";%s', $data), $top),
    );
};

$unreadable = static fn(string $why): CannotJudge => CannotJudge::because(sprintf('/p/coverage.php cannot be read as a coverage map: %s', $why));

it('reads a report in each format php-code-coverage writes from 14.3, its lines sorted by file where the data says they are not', function (int $format) use ($report): void {
    $read = SerializedReport::read('/p/coverage.php', $report($format));

    expect($read)->toBeInstanceOf(SerializedReport::class)
        ->and($read instanceof SerializedReport ? [$read->basePath(), $read->testIds(), $read->lineCoverage(), $read->times()] : [])
        ->toBe([
            '/project/src/',
            [7 => 'T\B::b', 0 => 'T\A::a'],
            ['Ann.php' => [1 => [], 2 => [0]], 'Zed.php' => [3 => [7, 0], 4 => null]],
            ['T\A::a' => 0.25, 'T\C::c' => 2.0],
        ]);
})->with([3, 4, 5]);

it('keeps the files in their order where the data says they are sorted', function () use ($report): void {
    $read = SerializedReport::read('/p/coverage.php', $report(5, ['sorted' => true]));

    expect($read instanceof SerializedReport ? array_keys($read->lineCoverage()) : $read)->toBe(['Zed.php', 'Ann.php']);
});

it('reads a driver that says the granularity it measured at', function (string $granularity) use ($report): void {
    $build = ['timestamp' => 't', 'runtime' => ['name' => 'PHP', 'version' => '8.5.7', 'vendorUrl' => 'u'], 'phpCodeCoverage' => [
        'version' => '14.6.0',
        'serializationFormat' => 5,
        'driverInformation' => ['name' => 'Xdebug', 'version' => '3.5.0', 'granularity' => $granularity],
    ], 'git' => ['originUrl' => 'o', 'branch' => 'b', 'commit' => 'c', 'status' => '', 'isClean' => true]];

    expect(SerializedReport::read('/p/coverage.php', $report(5, ['build' => $build])))->toBeInstanceOf(SerializedReport::class);
})->with(['Line', 'LineAndBranch', 'LineBranchAndPath']);

it('refuses a text that is not a report it reads, saying why', function (string $text, string $why) use ($unreadable): void {
    expect(SerializedReport::read('/p/coverage.php', $text))->toEqual($unreadable($why));
})->with([
    'not php-code-coverage\'s' => ['<?php return [];', 'it is not the PHP php-code-coverage writes'],
    'code after its end' => [
        "<?php // phpunit/php-code-coverage serialization format 4\nreturn \\unserialize(<<<'END_OF_COVERAGE_SERIALIZATION'\nN;\nEND_OF_COVERAGE_SERIALIZATION\n);\necho 1;",
        'it is not the PHP php-code-coverage writes',
    ],
    'an earlier format' => [
        "<?php // phpunit/php-code-coverage serialization format 2\nreturn \\unserialize(<<<'END_OF_COVERAGE_SERIALIZATION'\nN;\nEND_OF_COVERAGE_SERIALIZATION\n);",
        'it is in serialization format 2, and the gate reads formats 3, 4, 5',
    ],
    'a later format' => [
        "<?php // phpunit/php-code-coverage serialization format 6\nreturn \\unserialize(<<<'END_OF_COVERAGE_SERIALIZATION'\nN;\nEND_OF_COVERAGE_SERIALIZATION\n);",
        'it is in serialization format 6, and the gate reads formats 3, 4, 5',
    ],
    'no serialized value' => [
        "<?php // phpunit/php-code-coverage serialization format 4\nreturn \\unserialize(<<<'END_OF_COVERAGE_SERIALIZATION'\na:1:{\nEND_OF_COVERAGE_SERIALIZATION\n);",
        'its text is not one serialized value',
    ],
]);

it('refuses a report whose parts php-code-coverage would not read, saying which', function (array $changes, string $key) use ($report, $unreadable): void {
    expect(SerializedReport::read('/p/coverage.php', $report(5, $changes)))->toEqual($unreadable(sprintf("it holds no valid '%s'", $key)));
})->with([
    'no timestamp' => [['build' => ['runtime' => [], 'phpCodeCoverage' => []]], 'buildInformation'],
    'a granularity no driver measures at' => [['build' => [
        'timestamp' => 't',
        'runtime' => ['name' => 'PHP', 'version' => '8.5.7', 'vendorUrl' => 'u'],
        'phpCodeCoverage' => ['version' => '14.6.0', 'serializationFormat' => 5, 'driverInformation' => ['name' => 'PCOV', 'version' => '1', 'granularity' => 'line']],
    ]], 'buildInformation'],
    'a driver with no name' => [['build' => [
        'timestamp' => 't',
        'runtime' => ['name' => 'PHP', 'version' => '8.5.7', 'vendorUrl' => 'u'],
        'phpCodeCoverage' => ['version' => '14.6.0', 'serializationFormat' => 5, 'driverInformation' => ['name' => '', 'version' => '1']],
    ]], 'buildInformation'],
    'a commit that does not say whether it is clean' => [['build' => [
        'timestamp' => 't',
        'runtime' => ['name' => 'PHP', 'version' => '8.5.7', 'vendorUrl' => 'u'],
        'phpCodeCoverage' => ['version' => '14.6.0', 'serializationFormat' => 5, 'driverInformation' => ['name' => 'PCOV', 'version' => '1']],
        'git' => ['originUrl' => 'o', 'branch' => 'b', 'commit' => 'c', 'status' => ''],
    ]], 'buildInformation'],
    'a base path that is not text' => [['base' => 1], 'basePath'],
    'coverage data of another class' => [['class' => 'App\ProcessedCodeCoverageData'], 'codeCoverage'],
    'a line keyed by text' => [['lines' => ['A.php' => ['one' => []]]], 'codeCoverage'],
    'a line\'s test that is not an index' => [['lines' => ['A.php' => [1 => ['T::a']]]], 'codeCoverage'],
    'a file\'s lines that are not a list' => [['lines' => ['A.php' => 1]], 'codeCoverage'],
    'a test indexed by text' => [['ids' => ['T::a' => '0']], 'codeCoverage'],
    'a sorted flag that is not a boolean' => [['sorted' => 0], 'codeCoverage'],
    'a result with no time' => [['results' => ['T::a' => ['size' => 'small']]], 'testResults'],
    'a result timed as text' => [['results' => ['T::a' => ['time' => '1']]], 'testResults'],
]);

it('raises no warning for a text that is not one serialized value', function (): void {
    error_clear_last();

    expect(SerializedReport::read('/p/coverage.php', "<?php // phpunit/php-code-coverage serialization format 4\nreturn \\unserialize(<<<'END_OF_COVERAGE_SERIALIZATION'\na:1:{\nEND_OF_COVERAGE_SERIALIZATION\n);"))
        ->toBeInstanceOf(CannotJudge::class)
        ->and(error_get_last())->toBeNull();
});

it('makes no object of any class the report names', function () use ($report): void {
    $read = SerializedReport::read('/p/coverage.php', $report(5, ['class' => ArrayObject::class]));

    expect($read)->toBeInstanceOf(CannotJudge::class);
});
