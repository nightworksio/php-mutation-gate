<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use NightWorksIO\MutationGate\Cli\GateApplication;
use NightWorksIO\MutationGate\Cli\Serve\Serving;
use NightWorksIO\MutationGate\Core\Runner\Version;
use NightWorksIO\MutationGate\Tests\Support\Commands;
use NightWorksIO\MutationGate\Tests\Support\MutatePlugin;
use NightWorksIO\MutationGate\Tests\Support\Printed;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\Tree;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;

$console = static fn(): Application => Commands::console(Tree::root());

it('is the mutation-gate command line', function () use ($console): void {
    expect($console()->getName())->toBe('mutation-gate');
});

it('says which gate Composer installed when asked its version', function () use ($console): void {
    $tester = new ApplicationTester($console());
    $code = $tester->run(['--version' => true]);
    $said = trim(Printed::by($tester->getOutput()));

    expect($code)->toBe(0)
        ->and($said)->not->toBe('mutation-gate')
        ->and($said)->toBe(sprintf(
            'mutation-gate %s',
            Version::of(
                'nightworksio/mutation-gate',
                InstalledVersions::getPrettyVersion('nightworksio/mutation-gate') ?? '',
                InstalledVersions::getReference('nightworksio/mutation-gate') ?? '',
            )->spelt(),
        ));
});

it('offers every command the command-line reference lists', function (string $command) use ($console): void {
    expect($console()->has($command))->toBeTrue();
})->with([
    'mutators',
    'machine',
    'config:suggest',
    'run',
    'plan',
    'verdict',
    'baseline',
    'coverage',
    'reproduce',
    'survivors',
    'leftovers',
    'explain',
    'digest',
    'tests',
    'stub',
    'triage',
    'affected',
    'watch',
    'pre-push',
    'pre-commit',
    'serve',
    'hook',
    'init',
    'import',
    'config:show',
    'config:schema',
    'dashboard',
    'pest:patch',
    'infection:patch',
    'migrate',
    'doctor',
    'lsp',
]);

it('hands the commands a daemon serves to one that serves the project', function () use ($console): void {
    expect(new ReflectionProperty(GateApplication::class, 'serving')->getValue($console()))->toBeInstanceOf(Serving::class);
});

it('runs the whole gate when no command is named, beginning with the config', function (): void {
    $tester = new ApplicationTester(Commands::console(Scratch::copy('tests/Fixtures/Projects/TwoRunners')));

    expect($tester->run([]))->toBe(2)
        ->and(Printed::by($tester->getOutput()))
        ->toBe("Both pestphp/pest-plugin-mutate and infection/infection are installed. Choose one: set runner in the config, or pass --runner.\n");
});

it('gives no command an option the console takes on every command', function () use ($console): void {
    $clashing = [];

    foreach ($console()->all() as $name => $command) {
        try {
            $command->mergeApplicationDefinition();
        } catch (LogicException $clash) {
            $clashing[] = sprintf('%s: %s', $name, $clash->getMessage());
        }
    }

    expect($clashing)->toBe([]);
});

it('accepts --no-extensions before any command, as a flag', function () use ($console): void {
    $options = $console()->getDefinition()->getOptions();

    expect(array_key_exists('no-extensions', $options))->toBeTrue()
        ->and(array_key_exists('no-extensions', $options) && $options['no-extensions']->acceptValue())->toBeFalse();
});

it('takes the config file, the context, the runner, the reports, the budget and the CI on any command', function () use (
    $console,
): void {
    $definition = $console()->getDefinition();

    expect($definition->getOption('config')->isValueRequired())->toBeTrue()
        ->and($definition->getOption('context')->isValueRequired())->toBeTrue()
        ->and($definition->getOption('runner')->isValueRequired())->toBeTrue()
        ->and($definition->getOption('report')->isArray())->toBeTrue()
        ->and($definition->getOption('report')->isValueRequired())->toBeTrue()
        ->and($definition->getOption('budget')->isValueRequired())->toBeTrue()
        ->and($definition->getOption('ci')->isValueOptional())->toBeTrue();
});

it('builds the config commands', function () use ($console): void {
    $tester = new ApplicationTester($console());

    expect($tester->run(['command' => 'config:schema']))->toBe(0)
        ->and(Printed::by($tester->getOutput()))
        ->toBe((string) file_get_contents(Tree::at('resources/mutation-gate.schema.json')));
});

it('answers with an exit code rather than ending the process', function () use ($console): void {
    expect($console()->isAutoExitEnabled())->toBeFalse();
});

it('patches Pest in the vendor directory Composer installed the project into', function (): void {
    $project = Scratch::directory();
    Scratch::write($project, 'composer.json', '{"config": {"vendor-dir": "lib/vendor"}}');

    MutatePlugin::pristine()->into(sprintf('%s/lib/vendor', $project));

    expect(Commands::run($project, 'pest:patch')->output)
        ->toBe("pest:patch patched 7 of the 7 files it changes in pest-plugin-mutate. pest:patch patched 4 of the 4 files it changes in pest.\n");
});
