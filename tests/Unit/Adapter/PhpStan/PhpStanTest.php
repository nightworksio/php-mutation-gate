<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\PhpStan\PhpStan;
use NightWorksIO\MutationGate\Adapter\PhpStan\TurboPlatform;
use NightWorksIO\MutationGate\Adapter\Process\LocalProcesses;
use NightWorksIO\MutationGate\Cli\SystemClock;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Config\Invalid;
use NightWorksIO\MutationGate\Core\Config\Problem;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Runner\ProcessCommand;
use NightWorksIO\MutationGate\Core\Runner\Ran;
use NightWorksIO\MutationGate\Core\Runner\Withheld;
use NightWorksIO\MutationGate\Tests\Fakes\ProcessesFake;
use NightWorksIO\MutationGate\Tests\Support\Configs;
use NightWorksIO\MutationGate\Tests\Support\FakeAnalyser;
use NightWorksIO\MutationGate\Tests\Support\PhpStanProjects;
use NightWorksIO\MutationGate\Tests\Support\Scratch;

afterEach(function (): void {
    Scratch::sweep();
    putenv('MUTATION_GATE_CONTRACT_TOKEN');
});

it('refuses a config option that is no path', function (): void {
    expect(PhpStan::fromOptions(Configs::options('{"config": 5}'), Scratch::directory(), new LocalProcesses(new SystemClock())))
        ->toEqual(Invalid::because(Problem::at('config', 'expected a path, got 5')));
});

it('cannot judge where it cannot write its own config', function (): void {
    $project = FakeAnalyser::phpstan('PHPStan - PHP Static Analysis Tool 2.2.16');
    Scratch::write($project, '.mutation-gate/phpstan', 'a file where the directory belongs');

    expect(PhpStanProjects::in($project)->findings(Paths::none(), Withheld::standard()))
        ->toEqual(CannotJudge::because(sprintf('The gate cannot write PHPStan\'s config for its checks to %s/.mutation-gate/phpstan/check.neon.', $project)));
});

it('cannot judge in a root that is not there, where its process never starts', function (): void {
    $gone = PhpStan::fromOptions(Configs::options('{}'), sprintf('%s/gone', Scratch::directory()), new LocalProcesses(new SystemClock()));

    expect($gone instanceof PhpStan ? $gone->identity(Withheld::standard()) : $gone)
        ->toEqual(CannotJudge::because('PHPStan has no config to read: add a phpstan.neon, or name one in staticCheck.config.'));
});

it('runs PHPStan with its turbo build for this machine where staticCheck.turbo is on, and without it where it is not', function (string $options, bool $loaded): void {
    $project = FakeAnalyser::phpstan('PHPStan - PHP Static Analysis Tool 2.2.16');
    $build = sprintf(
        '%s/vendor/phpstan/phpstan/turbo-ext/%s/phpstan_turbo-%d.%d%s.%s',
        $project,
        TurboPlatform::here(),
        PHP_MAJOR_VERSION,
        PHP_MINOR_VERSION,
        ZEND_THREAD_SAFE ? '-zts' : '',
        PHP_OS_FAMILY === 'Windows' ? 'dll' : 'so',
    );
    Scratch::write(dirname($build), basename($build), 'a turbo build');
    $processes = new ProcessesFake(static fn(): Ran => Ran::exited(0, 'PHPStan - PHP Static Analysis Tool 2.2.16'));
    $phpstan = PhpStan::fromOptions(Configs::options($options), $project, $processes);

    if ($phpstan instanceof PhpStan) {
        $phpstan->identity(Withheld::standard());
    }

    expect(array_map(static fn(ProcessCommand $command): bool => in_array(sprintf('-dextension=%s', $build), [...$command->arguments()], strict: true), $processes->ran()))
        ->toBe([$loaded]);
})->with([
    'on' => ['{"turbo": true}', true],
    'off' => ['{"turbo": false}', false],
])->skip(fn(): bool => extension_loaded('phpstan_turbo') || TurboPlatform::here() === '', 'this machine has no turbo build PHPStan ships, or has it loaded');

it('reads no dependents a check lists, finding them itself', function (): void {
    expect(PhpStanProjects::in(FakeAnalyser::phpstan('PHPStan - PHP Static Analysis Tool 2.2.16'))->readsDependents())->toBeFalse();
});
