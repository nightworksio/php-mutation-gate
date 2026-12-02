<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\CoveringFiles;
use NightWorksIO\MutationGate\Adapter\Pest\GateVariable;
use NightWorksIO\MutationGate\Adapter\Pest\Split\Streaming;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamPace;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamPlanFile;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamSlowdown;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamVerdicts;
use NightWorksIO\MutationGate\Adapter\Process\LiveProcesses;
use NightWorksIO\MutationGate\Core\Config\SlowdownCarry;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Runner\PhpUnitOption;
use NightWorksIO\MutationGate\Tests\Support\GateEnvironment;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\Tree;
use Pest\Mutate\Plugins\Mutate;

beforeEach(function (): void {
    GateEnvironment::clear();
});

afterEach(function (): void {
    GateEnvironment::restore();
    CoveringFiles::forget();
    Scratch::sweep();
});

it('cuts the test files into parts of about the same time, longest first, each beside its tests', function (): void {
    $units = [
        'tests/A.php' => ['files' => ['tests/A.php'], 'tests' => ['A::one', 'A::two']],
        'tests/B.php' => ['files' => ['tests/B.php'], 'tests' => ['B::one']],
        'tests/C.php' => ['files' => ['tests/C.php', 'tests/Helper.php'], 'tests' => ['C::one']],
    ];
    $times = ['A::one' => 2.0, 'A::two' => 2.0, 'B::one' => 3.0, 'C::one' => 1.0];

    expect(Streaming::cut($units, $times, 2))->toBe([
        ['files' => ['tests/A.php'], 'tests' => ['A::one', 'A::two']],
        ['files' => ['tests/C.php', 'tests/Helper.php', 'tests/B.php'], 'tests' => ['C::one', 'B::one']],
    ]);
});

it('gives its parts in their own order, whichever file the map lists first, and one empty part where there is no test file', function (): void {
    $units = [
        'tests/Short.php' => ['files' => ['tests/Short.php'], 'tests' => ['Short::one']],
        'tests/Long.php' => ['files' => ['tests/Long.php'], 'tests' => ['Long::one']],
    ];
    $times = ['Short::one' => 1.0, 'Long::one' => 9.0];

    expect(Streaming::cut($units, $times, 2))->toBe([
        ['files' => ['tests/Long.php'], 'tests' => ['Long::one']],
        ['files' => ['tests/Short.php'], 'tests' => ['Short::one']],
    ])
        ->and(Streaming::cut($units, $times, 0))->toBe(Streaming::cut($units, $times, 1))
        ->and(Streaming::cut([], [], 3))->toBe([['files' => [], 'tests' => []]]);
});

it('runs a part\'s files fastest first, one the map timed no test of after every one it did, then by path', function (): void {
    $units = [
        'tests/Contract/SlowTest.php' => ['files' => ['tests/Contract/SlowTest.php'], 'tests' => ['Slow::one', 'Slow::two']],
        'tests/Unit/FastTest.php' => ['files' => ['tests/Unit/FastTest.php'], 'tests' => ['Fast::one']],
        'tests/Unit/NewTest.php' => ['files' => ['tests/Unit/NewTest.php'], 'tests' => ['New::one']],
        'tests/Unit/AlsoNewTest.php' => ['files' => ['tests/Unit/AlsoNewTest.php'], 'tests' => ['AlsoNew::one']],
        'tests/Unit/EvenTest.php' => ['files' => ['tests/Unit/EvenTest.php'], 'tests' => ['Even::one']],
    ];
    $times = ['Slow::one' => 30.0, 'Slow::two' => 30.0, 'Fast::one' => 0.1, 'Even::one' => 0.1];

    expect(Streaming::cut($units, $times, 1))->toBe([[
        'files' => [
            'tests/Unit/EvenTest.php',
            'tests/Unit/FastTest.php',
            'tests/Contract/SlowTest.php',
            'tests/Unit/AlsoNewTest.php',
            'tests/Unit/NewTest.php',
        ],
        'tests' => ['Even::one', 'Fast::one', 'Slow::one', 'Slow::two', 'AlsoNew::one', 'New::one'],
    ]]);
});

it('makes no more parts than there are test files', function (): void {
    $units = ['tests/A.php' => ['files' => ['tests/A.php'], 'tests' => ['A::one']]];

    expect(Streaming::cut($units, [], 8))->toBe([['files' => ['tests/A.php'], 'tests' => ['A::one']]]);
});

it('keeps a file two parts need in each, once', function (): void {
    $units = [
        'tests/A.php' => ['files' => ['tests/A.php', 'tests/Shared.php'], 'tests' => ['A::one']],
        'tests/B.php' => ['files' => ['tests/B.php', 'tests/Shared.php'], 'tests' => ['B::one']],
    ];

    expect(Streaming::cut($units, ['A::one' => 1.0, 'B::one' => 1.0], 2))->toBe([
        ['files' => ['tests/A.php', 'tests/Shared.php'], 'tests' => ['A::one']],
        ['files' => ['tests/B.php', 'tests/Shared.php'], 'tests' => ['B::one']],
    ]);
});

it('runs the whole suite in one part where it knows no test file', function (): void {
    expect(Streaming::cut([], [], 4))->toBe([['files' => [], 'tests' => []]]);
});

it('streams no pass of killers whose ids PHPUnit could not read back from a file, and writes none', function (): void {
    $directory = Scratch::directory();
    $streaming = new Streaming($directory, [], [], 1, 1, new LiveProcesses());

    expect($streaming->killersPass(1, ['m1' => ['f1', 1, "P\\Tests\\MoneySpec::it adds\nand more", []]], StreamVerdicts::none()))->toEqual(NotGiven::value())
        ->and(glob(sprintf('%s/*', $directory)))->toBe([]);
});

it('starts no stream of a pass whose tests no loaded file declares, leaving their mutants to their own runs', function (): void {
    $directory = Scratch::directory();
    CoveringFiles::forget(Scratch::directory());
    $verdicts = StreamVerdicts::none();
    $streaming = new Streaming($directory, [], [], 1, 1, new LiveProcesses());

    expect($streaming->pass(1, ['m1' => ['f1', 1, '', []]], ['m1' => ['Never\\Loaded::test']], $verdicts))->toBe($verdicts)
        ->and(glob(sprintf('%s/*', $directory)))->toBe([]);
});

it('names each stream\'s covering tests by their ids where it runs them alone, and none where it runs whole files or records lines for a kept map', function (bool $coveringOnly, bool $records, bool $named): void {
    $directory = Scratch::directory();
    $recording = $records ? Scratch::directory() : '';
    $test = sprintf('%s::it_streams', $this::class);
    CoveringFiles::forget(Tree::at('tests/Unit/Adapter/Pest/Split'));
    $streaming = new Streaming($directory, [], ['-r', 'exit(0);', '--'], 1, 1, new LiveProcesses(), $recording, coveringOnly: $coveringOnly);
    $streaming->pass(1, ['m1' => ['f1', 1, '', []]], ['m1' => [$test]], StreamVerdicts::none());
    $ids = sprintf('%s/selected-1-0.ids', $directory);

    expect(is_file($ids) ? file_get_contents($ids) : '')->toBe($named ? sprintf("%s\n", $test) : '');
})->with([
    'covering tests only' => [true, false, true],
    'whole files' => [false, false, false],
    'lines recorded for a kept map' => [true, true, false],
]);

it('starts a stream on a plan that holds what it was told, written with its slashes plain, and without the variables that make Pest\'s own process mutate', function (): void {
    $directory = Scratch::directory();
    $test = sprintf('%s::it_streams', $this::class);
    $seen = sprintf('%s/seen.json', $directory);
    $reads = sprintf(
        'file_put_contents(%s, json_encode([getenv(%s), getenv(%s)]));',
        var_export($seen, return: true),
        var_export(Mutate::ENV_MUTATION_TESTING, return: true),
        var_export(GateVariable::Results->value, return: true),
    );
    $held = [];

    foreach ([Mutate::ENV_MUTATION_TESTING => '1', GateVariable::Results->value => '/tmp/results.jsonl', GateVariable::StepFloor->value => '3'] as $name => $value) {
        $held[$name] = [getenv($name), array_key_exists($name, $_SERVER) ? $_SERVER[$name] : NotGiven::value()];
        putenv(sprintf('%s=%s', $name, $value));
        $_SERVER[$name] = $value;
    }

    try {
        CoveringFiles::forget(Tree::at('tests/Unit/Adapter/Pest/Split'));
        new Streaming($directory, [], ['-r', $reads, '--'], 1, 1, new LiveProcesses())
            ->pass(1, ['m1' => ['f1', 1, '', []]], ['m1' => [$test]], StreamVerdicts::none());
    } finally {
        foreach ($held as $name => [$value, $served]) {
            putenv($value === false ? $name : sprintf('%s=%s', $name, $value));
            unset($_SERVER[$name]);

            if (! $served instanceof NotGiven) {
                $_SERVER[$name] = $served;
            }
        }
    }

    $written = (string) file_get_contents(sprintf('%s/plan-1-0.json', $directory));
    $plan = json_decode($written, associative: true);

    expect($written)->toContain(sprintf('"live":"%s"', $directory))
        ->and(is_array($plan) ? array_intersect_key($plan, ['multiple' => 0, 'stepFloor' => 0, 'bootOnce' => 0, 'recording' => 0]) : [])
        ->toBe(['multiple' => 0, 'stepFloor' => 3, 'recording' => '', 'bootOnce' => false])
        ->and(json_decode((string) file_get_contents($seen), associative: true))->toBe([false, false]);
});

it('starts each stream in a stopped one\'s place at the backoff times the slowdown the stopped one reached, so repeated stops grow it', function (): void {
    $directory = Scratch::directory();
    $class = $this::class;
    $tests = [sprintf('%s::first', $class), sprintf('%s::second', $class), sprintf('%s::third', $class)];
    CoveringFiles::forget(Tree::at('tests/Unit/Adapter/Pest/Split'));
    $stuck = <<<'PHP'
        $plan = json_decode((string) file_get_contents((string) getenv('MUTATION_GATE_SPLIT_PLAN')), true);
        $ids = array_values(array_filter(explode("\n", (string) file_get_contents($argv[2]))));
        file_put_contents(sprintf('%s/live-%d', $plan['live'], getmypid()), json_encode(['t' => $ids[0], 'd' => 0, 's' => $plan['slowdown'] + 0.5]));
        sleep(30);
        PHP;
    $streaming = new Streaming($directory, [], ['-r', $stuck, '--'], 1, 1, new LiveProcesses(), coveringOnly: true, pace: new StreamPace(on: true, backoff: 2.0));

    $streaming->pass(1, ['m1' => ['f1', 1, '', []]], ['m1' => $tests], StreamVerdicts::none());
    $slowdowns = [];

    foreach ([0, 1, 2] as $at) {
        $plan = StreamPlanFile::read(sprintf('%s/plan-1-%d.json', $directory, $at));
        $slowdowns[] = $plan === false ? 0.0 : $plan->slowdown;
    }

    expect($slowdowns)->toBe([1.0, 3.0, 7.0])
        ->and(is_file(sprintf('%s/plan-1-3.json', $directory)))->toBeFalse();
});

it('starts each pass\'s streams at the highest slowdown the streams of the pass before measured themselves at', function (): void {
    $directory = Scratch::directory();
    $results = sprintf('%s/results.json', Scratch::directory());
    $class = $this::class;
    CoveringFiles::forget(Tree::at('tests/Unit/Adapter/Pest/Split'));
    $measured = <<<'PHP'
        $plan = json_decode((string) file_get_contents((string) getenv('MUTATION_GATE_SPLIT_PLAN')), true);
        file_put_contents(sprintf('%s/live-%d', $plan['live'], getmypid()), json_encode(['m' => $plan['slowdown'] + 1.5]));
        PHP;
    $streaming = new Streaming(
        $directory,
        [],
        ['-r', $measured, '--'],
        1,
        1,
        new LiveProcesses(),
        coveringOnly: true,
        pace: new StreamPace(on: true),
        slowdown: StreamSlowdown::carried(SlowdownCarry::Shard, $results),
    );

    $streaming->pass(1, ['m1' => ['f1', 1, '', []]], ['m1' => [sprintf('%s::first', $class)]], StreamVerdicts::none());
    $streaming->pass(2, ['m1' => ['f1', 1, '', []]], ['m1' => [sprintf('%s::first', $class)]], StreamVerdicts::none());
    $slowdowns = [];

    foreach ([1, 2] as $pass) {
        $plan = StreamPlanFile::read(sprintf('%s/plan-%d-0.json', $directory, $pass));
        $slowdowns[] = $plan === false ? 0.0 : $plan->slowdown;
    }

    expect($slowdowns)->toBe([1.0, 2.5])
        ->and(StreamSlowdown::carried(SlowdownCarry::Shard, $results)->start())->toBe(4.0);
});

/**
 * A stream's run that says the arguments it was started with, and where it says them.
 *
 * @return array{list<string>, string}
 */
function streamSayingItsArguments(): array
{
    $said = sprintf('%s/arguments.json', Scratch::directory());

    return [['-r', sprintf('file_put_contents(%s, json_encode(array_slice($argv, 1)));', var_export($said, return: true)), '--'], $said];
}

it('starts a pass of killers on their ids in a file, one named by digits among them, then the test files that declare them', function (): void {
    $directory = Scratch::directory();
    [$run, $said] = streamSayingItsArguments();
    $test = sprintf('%s::it_streams', $this::class);
    CoveringFiles::forget(Tree::at('tests/Unit/Adapter/Pest/Split'));

    new Streaming($directory, [], $run, 1, 1, new LiveProcesses())
        ->killersPass(1, ['m1' => ['f1', 1, $test, []], 'm2' => ['f1', 2, '7', []]], StreamVerdicts::none());
    $ids = sprintf('%s/killers-1.ids', $directory);

    expect(json_decode((string) file_get_contents($said), associative: true))->toBe([PhpUnitOption::TestIdFilterFile->value, $ids, __FILE__])
        ->and(file_get_contents($ids))->toBe(sprintf("%s\n7\n", $test));
});

it('starts a stream of its covering tests alone on their ids in a file, then the test files that declare them', function (): void {
    $directory = Scratch::directory();
    [$run, $said] = streamSayingItsArguments();
    $test = sprintf('%s::it_streams', $this::class);
    CoveringFiles::forget(Tree::at('tests/Unit/Adapter/Pest/Split'));

    new Streaming($directory, [], $run, 1, 1, new LiveProcesses(), coveringOnly: true)
        ->pass(1, ['m1' => ['f1', 1, '', []]], ['m1' => [$test]], StreamVerdicts::none());

    expect(json_decode((string) file_get_contents($said), associative: true))
        ->toBe([PhpUnitOption::TestIdFilterFile->value, sprintf('%s/selected-1-0.ids', $directory), __FILE__]);
});

it('leaves a stream that records its tests\' lines an empty file to record them in', function (): void {
    $recording = Scratch::directory();
    $test = sprintf('%s::it_streams', $this::class);
    CoveringFiles::forget(Tree::at('tests/Unit/Adapter/Pest/Split'));

    new Streaming(Scratch::directory(), [], ['-r', 'exit(0);', '--'], 1, 1, new LiveProcesses(), $recording)
        ->pass(1, ['m1' => ['f1', 1, '', []]], ['m1' => [$test]], StreamVerdicts::none());
    $recorded = sprintf(Streaming::RECORDED, $recording, 1, 0);

    expect(is_file($recorded) ? file_get_contents($recorded) : false)->toBe('');
});
