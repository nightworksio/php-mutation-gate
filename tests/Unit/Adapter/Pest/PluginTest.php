<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\ChildRecording;
use NightWorksIO\MutationGate\Adapter\Pest\GateVariable;
use NightWorksIO\MutationGate\Adapter\Pest\Order\Seed;
use NightWorksIO\MutationGate\Adapter\Pest\Plugin;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\Guard;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\KillerFile;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\LastError;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\Naming;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\Off;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\Recorder;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\RecordLine;
use NightWorksIO\MutationGate\Adapter\PhpUnit\IssueKillers;
use NightWorksIO\MutationGate\Adapter\Process\LiveProcesses;
use NightWorksIO\MutationGate\Cli\PestPlugin;
use NightWorksIO\MutationGate\Core\Test\RunIssues;
use NightWorksIO\MutationGate\Tests\Support\Environment;
use NightWorksIO\MutationGate\Tests\Support\GateEnvironment;
use NightWorksIO\MutationGate\Tests\Support\PhpUnitEvents;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\Tree;
use PHPUnit\Event\Facade;

/** The Pest adapter's plugin, reading issues as the plugin this package lists hands it the reader. */
function pestPlugin(): Plugin
{
    return new Plugin(static fn(): RunIssues => IssueKillers::ofThisRun(), LastError::file(...), new LiveProcesses());
}

/**
 * Runs with only these of the variables the plugin reads set, and the rest
 * unset. Where this suite runs in a mutant's own process, as the gate's own
 * run on this package starts it, they name that process's results, mutated
 * copy and order, which no test here may write to or read.
 *
 * @template T of object
 *
 * @param  array<string, string> $set
 * @param  Closure(): T          $run
 * @return T
 */
function withPluginVariables(array $set, Closure $run): object
{
    return Environment::during([...array_fill_keys(GateEnvironment::names(), null), ...$set], $run);
}

/**
 * A plugin booted with only these of the variables it reads set.
 *
 * @param array<string, string> $set
 */
function pluginBootedWith(array $set): Plugin
{
    return withPluginVariables($set, static function (): Plugin {
        $plugin = pestPlugin();
        $plugin->boot();

        return $plugin;
    });
}

/**
 * A process's arguments as the plugin hands them on, with only these of the
 * variables it reads set.
 *
 * @param  array<string, string> $set
 * @param  array<int, string>    $arguments
 * @return list<string>
 */
function argumentsHandledWith(array $set, array $arguments): array
{
    $handled = withPluginVariables($set, static fn(): ArrayObject => new ArrayObject(pestPlugin()->handleArguments($arguments)));

    return array_values($handled->getArrayCopy());
}

it('records, guards, names no killer and no test, and orders nothing until Pest boots it', function (): void {
    expect(pestPlugin()->recorder())->toBe(Off::Recording)
        ->and(pestPlugin()->guard())->toBe(Off::Guarding)
        ->and(pestPlugin()->killers())->toBe(Off::NamingKillers)
        ->and(pestPlugin()->naming())->toBe(Off::NamingTests)
        ->and(pestPlugin()->seeder())->toBe(Off::Ordering)
        ->and(pestPlugin()->stop())->toBe(Off::Stopping);
});

it('names the tests of a run that lists them for the adapter, writing the names when the run ends', function (): void {
    $names = sprintf('%s/names.json', Scratch::untilExit());
    $plugin = pluginBootedWith([GateVariable::Names->value => $names]);
    $plugin->finish();
    $named = json_decode((string) file_get_contents($names), associative: true);

    expect($plugin->naming())->toBeInstanceOf(Naming::class)
        ->and($plugin->guard())->toBe(Off::Guarding)
        ->and(is_array($named) ? array_column($named, 'description', 'test') : [])
        ->toHaveKey(sprintf('P\\Tests\\Unit\\Adapter\\Pest\\PluginTest::%s', '__pest_evaluable_it_names_the_tests_of_a_run_that_lists_them_for_the_adapter__writing_the_names_when_the_run_ends'));
});

it('leaves the arguments of a process that is no mutant\'s as they are', function (): void {
    expect(argumentsHandledWith([], [2 => 'vendor/bin/pest', 5 => '--cache-directory', 6 => '/v/.temp']))
        ->toBe(['vendor/bin/pest', '--cache-directory', '/v/.temp']);
});

it('drops --bail from a mutant\'s own process under a full kill matrix', function (): void {
    $arguments = [2 => 'vendor/bin/pest', 5 => '--bail', 6 => '--parallel'];
    $full = argumentsHandledWith([Recorder::MUTATED => __FILE__, GateVariable::KillMatrix->value => 'full'], $arguments);
    $first = argumentsHandledWith(
        [Recorder::MUTATED => __FILE__, GateVariable::KillMatrix->value => 'first-killer'],
        $arguments,
    );

    expect($full)->toBe(['vendor/bin/pest', '--parallel'])
        ->and($first)->toBe(['vendor/bin/pest', '--bail', '--parallel']);
});

it('guards a run the adapter starts on one mutant, writing what it saw when the run ends', function (): void {
    $guard = sprintf('%s/guard.json', Scratch::untilExit());
    $plugin = pluginBootedWith([Recorder::MUTANT => __FILE__, GateVariable::Guard->value => $guard]);

    pestPlugin()->finish();
    $unwatched = is_file($guard);
    $plugin->finish();

    expect($plugin->guard())->toBeInstanceOf(Guard::class)
        ->and($plugin->recorder())->toBe(Off::Recording)
        ->and($unwatched)->toBeFalse()
        ->and(json_decode((string) file_get_contents($guard), associative: true))->toMatchArray(['before' => true, 'loaded' => true]);
});

it('writes what the guard saw as Pest terminates it, before a fatal error\'s exit leaves the rest of shutdown uncalled', function (): void {
    $guard = sprintf('%s/guard.json', Scratch::untilExit());
    $plugin = pluginBootedWith([Recorder::MUTANT => __FILE__, GateVariable::Guard->value => $guard]);

    pestPlugin()->terminate();
    $unwatched = is_file($guard);
    $plugin->terminate();

    expect($unwatched)->toBeFalse()
        ->and(json_decode((string) file_get_contents($guard), associative: true))->toMatchArray(['before' => true, 'loaded' => true]);
});

it('writes the original as loaded where the last error PHP raised stands in it, and only there', function (): void {
    $root = (string) realpath(Scratch::untilExit());
    $original = sprintf('%s/A.php', $root);
    file_put_contents($original, '<?php');
    $guarded = static function (string $erredIn) use ($root, $original): mixed {
        $guard = sprintf('%s/%s.json', $root, $erredIn === '' ? 'none' : 'erred');
        $plugin = withPluginVariables(
            [Recorder::MUTANT => $original, GateVariable::Guard->value => $guard],
            static function () use ($erredIn): Plugin {
                $plugin = new Plugin(
                    static fn(): RunIssues => IssueKillers::ofThisRun(),
                    static fn(): string => $erredIn,
                    new LiveProcesses(),
                );
                $plugin->boot();

                return $plugin;
            },
        );
        $plugin->terminate();

        return json_decode((string) file_get_contents($guard), associative: true);
    };

    expect($guarded($original))->toMatchArray(['loaded' => true])
        ->and($guarded(''))->toMatchArray(['loaded' => false]);
});

it('records nothing and names no killer when Pest boots it outside the adapter\'s runs', function (): void {
    $plugin = pluginBootedWith([]);

    expect($plugin->recorder())->toBe(Off::Recording)
        ->and($plugin->killers())->toBe(Off::NamingKillers);
});

it('records where the adapter asks when Pest boots it', function (): void {
    $plugin = pluginBootedWith([GateVariable::Results->value => '/r/results.jsonl']);

    expect($plugin->recorder())->toBeInstanceOf(Recorder::class);
});

it('is the Pest plugin this package\'s composer.json lists', function (): void {
    $manifest = json_decode((string) file_get_contents(Tree::at('composer.json')), associative: true);

    expect($manifest)->toHaveKey('extra.pest.plugins', [PestPlugin::class]);
});

it('loads the bridges to the registered mutators the adapter wrote, as it boots', function (): void {
    $bridges = sprintf('%s/bridges.php', Scratch::untilExit());
    file_put_contents($bridges, "<?php\n\nfunction pluginLoadedTheBridges(): bool\n{\n    return true;\n}\n");
    pluginBootedWith([GateVariable::Mutators->value => $bridges]);

    expect(function_exists('pluginLoadedTheBridges'))->toBeTrue();
});

it('records a mutant\'s own process\'s arguments as Pest gave them, and a replay takes the order of the copy it names', function (): void {
    $directory = Scratch::directory();
    $results = sprintf('%s/results.jsonl', $directory);
    $order = sprintf('%s/order', $directory);
    Scratch::write(Seed::directoryOf($order, '/tmp/mutations/abc'), Seed::HISTORY, '{}');
    $arguments = [2 => 'vendor/bin/pest', 5 => '--bail'];

    $replayed = argumentsHandledWith([
        Recorder::MUTATED => '/tmp/originals/copy.php',
        GateVariable::Results->value => $results,
        GateVariable::Order->value => $order,
        GateVariable::OrderOf->value => '/tmp/mutations/abc',
    ], $arguments);
    $own = argumentsHandledWith([Recorder::MUTATED => '/tmp/mutations/other', GateVariable::Order->value => $order], $arguments);

    expect(KillerFile::taken(KillerFile::beside($results, '/tmp/originals/copy.php'), '/tmp/originals/copy.php'))
        ->toBe([RecordLine::arguments('/tmp/originals/copy.php', ['vendor/bin/pest', '--bail'])])
        ->and($replayed)->toContain(sprintf('--cache-directory=%s/abc/run-%d', $order, getmypid()))
        ->and($own)->toBe(['vendor/bin/pest', '--bail']);
});

it('names each test of a run that counts its processes\' lines to the processes it starts, as Pest boots it', function (): void {
    $instance = new ReflectionProperty(Facade::class, 'instance');
    $kept = $instance->getValue();
    $events = new Facade();
    $instance->setValue(null, $events);
    pluginBootedWith([GateVariable::ChildLines->value => '/nowhere/lines']);
    $instance->setValue(null, $kept);
    $running = Environment::during([ChildRecording::TEST => null], static function () use ($events): ArrayObject {
        PhpUnitEvents::started($events);

        return new ArrayObject([getenv(ChildRecording::TEST)]);
    });

    expect($running->getArrayCopy())->toBe([PhpUnitEvents::runningId()]);
});
