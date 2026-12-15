<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/*
 * G4 — no dev dependency is reachable from the code that ships, and every
 * dependency is used.
 *
 * `src` and each plugin's `src` are what a project that requires this package
 * runs. Anything they name that only `require-dev` installs is absent there,
 * and the first a user hears of it is a fatal error in their CI.
 */

$configuration = new Configuration()
    // A dev tool invoked from a composer script is never named in PHP, so every
    // dev dependency is either used in code or listed below with what runs it.
    ->enableAnalysisOfUnusedDevDependencies()
    ->addPathToScan(__DIR__ . '/src', isDev: false)
    ->addPathToScan(__DIR__ . '/plugins/default/src', isDev: false)
    ->addPathToScan(__DIR__ . '/plugins/laravel/src', isDev: false)
    ->addPathToScan(__DIR__ . '/plugins/symfony/src', isDev: false)
    ->addPathToScan(__DIR__ . '/plugins/security/src', isDev: false)
    ->addPathToScan(__DIR__ . '/tests', isDev: true)
    ->addPathToScan(__DIR__ . '/plugins/default/tests', isDev: true)
    ->addPathToScan(__DIR__ . '/plugins/laravel/tests', isDev: true)
    ->addPathToScan(__DIR__ . '/plugins/symfony/tests', isDev: true)
    ->addPathToScan(__DIR__ . '/plugins/security/tests', isDev: true)
    ->addPathToScan(__DIR__ . '/phpstan', isDev: true)
    // The runner contract suite's fixture is a project of its own, with its own
    // dependencies.
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/fixture')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/infection-fixture')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/crash')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/reach')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/stall')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/heavy')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/hang')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/override')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/constants')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/interceptor')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/twins')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/streamed')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/fresh-order')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/spawned')
    ->addPathToExclude(__DIR__ . '/tests/Fixtures/Archive')
    ->addPathToExclude(__DIR__ . '/tests/Fixtures/CoverageReports')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/phpunit-fixture')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/phpspec-fixture')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/codeception-fixture')
    ->addPathToExclude(__DIR__ . '/tests/Contract/Runner/testo-fixture')
    ->addPathToExclude(__DIR__ . '/tests/Contract/StaticChecker/fixture')
    ->ignoreErrorsOnPackages(
        [
            // Included by phpstan.neon, which is configuration rather than code.
            'phpstan/phpstan-strict-rules',
            'phpstan/phpstan-deprecation-rules',
            'ergebnis/phpstan-rules',
            'shipmonk/phpstan-rules',
            'spaze/phpstan-disallowed-calls',
            'tomasvotruba/type-coverage',
            'tomasvotruba/cognitive-complexity',
            // Binaries a composer script runs.
            'laravel/pint',
            'rector/rector',
            'ergebnis/composer-normalize',
            'shipmonk/composer-dependency-analyser',
            // S2 — conflict-only: it fails resolution when a dependency has a
            // published advisory, and ships no code to name.
            'roave/security-advisories',
            // A floor only: PhpSpec's dispatcher implements these contracts,
            // and their releases before 3.5 declare implicitly nullable
            // parameters, which PHP 8.4 deprecates.
            'symfony/event-dispatcher-contracts',
            // A polyfill: on PHP 8.4 it defines array_first and array_last,
            // which the code calls as PHP's own functions.
            'symfony/polyfill-php85',
        ],
        [ErrorType::UNUSED_DEPENDENCY],
    )
    // The S3 proof store's client and the YAML and NEON config readers, which
    // are suggested rather than required: a project that keeps its ledger in a
    // bucket, or writes its config in YAML or NEON, installs the library, and
    // the gate builds each adapter only where it is chosen and installed.
    ->ignoreErrorsOnPackages(
        ['async-aws/core', 'async-aws/s3', 'symfony/yaml', 'nette/neon'],
        [ErrorType::DEV_DEPENDENCY_IN_PROD],
    )
    // The Pest adapter and its plugin run only in a project that runs Pest,
    // which installs these; composer.json suggests Pest, and its `conflict`
    // holds pest-plugin-mutate from 5.0.2 to below 6.0.
    ->ignoreErrorsOnPackages(
        ['pestphp/pest', 'pestphp/pest-plugin-mutate', 'phpunit/php-code-coverage', 'phpunit/phpunit'],
        [ErrorType::DEV_DEPENDENCY_IN_PROD],
    )
    // Pest's own dependency, installed wherever pestphp/pest is through
    // pest-plugin-arch: pest-plugin-mutate hands the Pest adapter each file
    // to mutate as Finder's SplFileInfo.
    ->ignoreErrorsOnPackages(['symfony/finder'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // The Infection adapter runs only in a project that runs Infection, which
    // requires these: it reads the project's infection.json5, and PHPUnit's XML
    // coverage and JUnit log. composer.json suggests each.
    ->ignoreErrorsOnPackages(['colinodell/json5'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // Importing an Infection config reads the installed Infection's own
    // profile list, where Infection is installed; it asks first.
    ->ignoreErrorsOnPackages(['infection/infection'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // The bridges to registered mutators implement Infection's mutator
    // contract, and load only in Infection's own process, where
    // infection/infection has installed it (ADR-0021).
    ->ignoreErrorsOnPackages(['infection/mutator'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // The PhpSpec adapter runs only in a project that runs PhpSpec, which
    // installs it; its launcher and extension load only in PhpSpec's own
    // process. composer.json suggests it.
    ->ignoreErrorsOnPackages(['phpspec/phpspec'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // The Codeception adapter runs only in a project that runs Codeception,
    // which installs it; its extension loads only in Codeception's own
    // process. composer.json suggests it.
    ->ignoreErrorsOnPackages(['codeception/codeception'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // The Testo adapter runs only in a project that runs Testo, which
    // installs it; its launcher, config and plugin load only in Testo's own
    // process. composer.json suggests it.
    ->ignoreErrorsOnPackages(['testo/testo'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // Testo's own packages, installed wherever testo/testo is: the console
    // the launcher runs, the group attribute the plugin reads tests' groups
    // from, and the container the plugin is configured through.
    ->ignoreErrorsOnPackages(
        ['testo/bridge-symfony-console', 'testo/filter', 'internal/container'],
        [ErrorType::SHADOW_DEPENDENCY],
    )
    // PhpSpec's own dependency, installed wherever phpspec/phpspec is: its
    // events reach the extension's listeners as its dispatcher's subscribers.
    // The package's own development holds it at the Symfony releases the
    // package supports.
    ->ignoreErrorsOnPackages(['symfony/event-dispatcher'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // Infection's own dependencies, installed wherever infection/infection
    // is: the tests a patched Infection hands the gate's silence limit are its
    // test framework adapter's, and the diff its mutant holds is deferred,
    // which the tests build a mutant with.
    ->ignoreErrorsOnPackages(
        ['infection/abstract-testframework-adapter', 'sanmai/later'],
        [ErrorType::SHADOW_DEPENDENCY],
    )
    ->ignoreErrorsOnExtension('ext-dom', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // A warm worker forks each mutant only where the PHP the runner starts
    // loads pcntl, and runs each fresh otherwise (ADR-0023);
    // composer.json suggests it.
    ->ignoreErrorsOnExtension('ext-pcntl', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // Pest's warm workers fork each mutant only where the PHP Pest starts
    // loads posix too, and a Laravel suite's children start on the test
    // database a first child migrated only where it loads PDO, as Laravel's
    // own database layer needs (ADR-0023); composer.json suggests both.
    ->ignoreErrorsOnExtension('ext-posix', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    ->ignoreErrorsOnExtension('ext-pdo', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // A client and a daemon of `serve` tell the process at the other end of
    // the socket only where PHP loads sockets, and run on their own otherwise
    // (ADR-0078); composer.json suggests it.
    ->ignoreErrorsOnExtension('ext-sockets', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // A ledger is read and written as zstd through the zstd extension only
    // where it is loaded, and through the zstd program or as gzip otherwise
    // (ADR-0085); composer.json suggests it, and a PHP without it declares
    // none of its functions.
    ->ignoreUnknownFunctions(['zstd_compress', 'zstd_uncompress_add', 'zstd_uncompress_init'])
    // A stream's parent records its lines and holds its children to its steps
    // through outbreak.so only where PHP loads it, and runs without otherwise
    // (ADR-0147); a PHP without it declares none of its functions.
    ->ignoreUnknownFunctionsRegex('~^outbreak_~')
    // A PHP process a coverage run's test starts records its lines through
    // Xdebug only where Xdebug is loaded with its coverage mode on, and through
    // pcov otherwise (ADR-0360); a PHP without it declares none of its functions.
    ->ignoreUnknownFunctions(['xdebug_get_code_coverage', 'xdebug_info', 'xdebug_start_code_coverage'])
    // The tests' stand-in for Laravel's testing declares the classes a warm
    // worker's child reads by name, where a test loads it; the gate requires
    // no Laravel.
    ->ignoreUnknownClassesRegex('~^Illuminate\\\\~');

// A stream's parent collects its lines through pcov where outbreak.so does not
// record them, only where pcov is loaded and enabled (ADR-0135); composer.json
// suggests it. Where PHP loads it, its functions are ext-pcov's, and a PHP
// without it declares none of them.
$configuration = extension_loaded('pcov')
    ? $configuration->ignoreErrorsOnExtension('ext-pcov', [ErrorType::SHADOW_DEPENDENCY])
    : $configuration->ignoreUnknownFunctionsRegex('~^pcov\\\\~');

// A stored zip is read back through the zip extension only in the test that
// checks a reader takes it, which is skipped where PHP does not load it.
return extension_loaded('zip')
    ? $configuration->ignoreErrorsOnExtension('ext-zip', [ErrorType::SHADOW_DEPENDENCY])
    : $configuration->ignoreUnknownClasses(['ZipArchive']);
