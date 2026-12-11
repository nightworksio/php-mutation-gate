<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Ternary\ArrayKeyExistsTernaryThenValueToCoalescingRector;
use Rector\CodingStyle\Rector\ArrowFunction\ArrowFunctionDelegatingCallToFirstClassCallableRector;
use Rector\Config\RectorConfig;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php71\Rector\FuncCall\RemoveExtraParametersRector;

$phpstanCache = __DIR__ . '/.phpstan-cache';

if (! is_dir($phpstanCache)) {
    mkdir($phpstanCache, recursive: true);
}

return RectorConfig::configure()
    // R3 — the same trees phpstan.neon and the Arch suite read, and the executables.
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/plugins',
        __DIR__ . '/tests',
        __DIR__ . '/phpstan',
        __DIR__ . '/bin/mutation-gate',
        __DIR__ . '/bin/mutation-gate-worker',
        __DIR__ . '/bin/mutation-gate-phpspec',
        __DIR__ . '/bin/mutation-gate-testo',
        __DIR__ . '/bin/mutation-gate-pest-worker',
        __DIR__ . '/bin/mutation-gate-pest-client',
    ])
    ->withPhpSets()
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        privatization: true,
    )
    ->withSkip([
        // An architecture rule names namespaces, and a namespace with no class
        // of that name is not a class constant.
        StringClassNameToClassConstantRector::class => [
            __DIR__ . '/tests/Arch',
            // Core reads #[Holds], PHPUnit's #[Group] and its #[Depends] from tokens by
            // their names, and names nothing of the attribute layer (A5) or of PHPUnit (A1).
            __DIR__ . '/src/Core/Php/HoldsReader.php',
            __DIR__ . '/src/Core/Php/DependsReader.php',
            // Core writes PhpSpec's exception into a spec by its name, and names nothing of PhpSpec (A1).
            __DIR__ . '/src/Core/Assertion/AssertionStyle.php',
            // A spec's parent as each file spells it, which a class constant would spell one way.
            __DIR__ . '/tests/Unit/Core/Stub/TestFileTest.php',
            // A warm worker's child reads Laravel's testing by its names, and the gate requires no Laravel (A1).
            __DIR__ . '/src/Adapter/Pest/Warm/Database/Laravel.php',
            // Core reads php-code-coverage's coverage data by its class's name, and names nothing of php-code-coverage (A1).
            __DIR__ . '/src/Core/Coverage/SerializedCoverage.php',
            // A runner names a fixture project's test by its class as the runner writes it, a class the package never loads.
            __DIR__ . '/tests/Unit/Adapter/Pest/FreshRunsTest.php',
            __DIR__ . '/tests/Contract/Runner/ControlsTest.php',
            __DIR__ . '/tests/Contract/Runner/KillsTest.php',
            __DIR__ . '/tests/Contract/Runner/Library.php',
            __DIR__ . '/tests/Contract/Runner/PhpUnitRuntimeTest.php',
            __DIR__ . '/tests/Contract/Runner/PhpUnitWarmTest.php',
            __DIR__ . '/tests/Contract/Runner/WarmControlsTest.php',
            __DIR__ . '/tests/Unit/Adapter/Infection/KillingTestsTest.php',
            __DIR__ . '/tests/Unit/Adapter/Infection/ResultsTest.php',
            __DIR__ . '/tests/Unit/Adapter/Native/MutantRunTest.php',
            __DIR__ . '/tests/Unit/Adapter/Native/MutationRunTest.php',
            __DIR__ . '/tests/Unit/Adapter/Native/Warm/WorkforceTest.php',
            __DIR__ . '/tests/Unit/Adapter/Pest/SelectionTest.php',
        ],
        // Pest binds a closure in a dataset to the test case before calling it,
        // and the closure of a static method cannot be bound.
        ArrowFunctionDelegatingCallToFirstClassCallableRector::class => [__DIR__ . '/tests'],
        // PHPUnit 13.5's exit code calculation takes a third argument the release Pest pins here does not declare,
        // and the gate passes it to whichever release the project installed.
        RemoveExtraParametersRector::class => [__DIR__ . '/src/Adapter/PhpUnit/IssueKillers.php'],
        // It writes `??` on an array subscript, which C9 refuses.
        ArrayKeyExistsTernaryThenValueToCoalescingRector::class,
        // The runner contract suite's fixture is a project of its own, written as a user's library is.
        __DIR__ . '/tests/Contract/Runner/fixture',
        __DIR__ . '/tests/Contract/Runner/infection-fixture',
        __DIR__ . '/tests/Contract/Runner/crash',
        __DIR__ . '/tests/Contract/Runner/reach',
        __DIR__ . '/tests/Contract/Runner/stall',
        __DIR__ . '/tests/Contract/Runner/heavy',
        __DIR__ . '/tests/Contract/Runner/hang',
        __DIR__ . '/tests/Contract/Runner/override',
        __DIR__ . '/tests/Contract/Runner/constants',
        __DIR__ . '/tests/Contract/Runner/interceptor',
        __DIR__ . '/tests/Contract/Runner/twins',
        __DIR__ . '/tests/Contract/Runner/streamed',
        __DIR__ . '/tests/Contract/Runner/spawned',
        __DIR__ . '/tests/Contract/Runner/phpunit-fixture',
        __DIR__ . '/tests/Contract/Runner/phpspec-fixture',
        __DIR__ . '/tests/Fixtures/Archive',
        // Each report is php-code-coverage's own output, byte for byte, which the readers are held to.
        __DIR__ . '/tests/Fixtures/CoverageReports',
        __DIR__ . '/tests/Contract/Runner/codeception-fixture',
        __DIR__ . '/tests/Contract/Runner/testo-fixture',
        // The static checker contract suite's fixture holds mutants, which are wrong on purpose.
        __DIR__ . '/tests/Contract/StaticChecker/fixture',
    ])
    ->withImportNames(importShortClasses: false)
    ->withPHPStanConfigs([__DIR__ . '/phpstan/rector.neon'])
    ->withCache(__DIR__ . '/.rector-cache', containerCacheDirectory: $phpstanCache);
