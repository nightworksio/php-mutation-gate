<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\Bridges;
use NightWorksIO\MutationGate\Adapter\Pest\Patching;
use NightWorksIO\MutationGate\Adapter\Pest\PestOptions;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Config\ChildCoverage;
use NightWorksIO\MutationGate\Core\Config\ChildProcesses;
use NightWorksIO\MutationGate\Core\Config\Invalid;
use NightWorksIO\MutationGate\Core\Config\Options;
use NightWorksIO\MutationGate\Core\Config\Preloaded;
use NightWorksIO\MutationGate\Core\Config\Problem;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Runner\LimitBounds;
use NightWorksIO\MutationGate\Core\Runner\PerTestLimit;
use NightWorksIO\MutationGate\Core\Runner\TighterSilence;
use NightWorksIO\MutationGate\Core\Test\Group;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Mutator\Engine\Enabled;
use NightWorksIO\MutationGate\Mutator\MutatorSet;
use NightWorksIO\MutationGate\Tests\Support\Configs;
use NightWorksIO\MutationGate\Tests\Support\Mutators\PlusToMinus;

it('is unpatched, with the tests under tests and the standard timeouts, where the config says nothing', function (): void {
    $read = PestOptions::read(Options::none());

    expect($read instanceof PestOptions ? [$read->patching(), $read->tests(), $read->bounds()] : $read)
        ->toEqual([Patching::off(), Paths::of(Path::of('tests')), LimitBounds::between(Seconds::of(10.0), Seconds::of(300.0))->tighterFor(TighterSilence::standard())->watchingEachTest(PerTestLimit::standard())]);
});

it('keeps each mutant\'s limit between the timeout and the most the flows write', function (): void {
    $read = PestOptions::read(Configs::options('{"timeout": 45, "most": 90}'));

    expect($read instanceof PestOptions ? $read->bounds() : $read)->toEqual(LimitBounds::between(Seconds::of(45.0), Seconds::of(90.0))->tighterFor(TighterSilence::standard())->watchingEachTest(PerTestLimit::standard()))
        ->and(PestOptions::read(Configs::options('{"most": "long"}')))->toBeInstanceOf(Invalid::class);
});

it('is patched with the canary group and the test directories the config names', function (): void {
    $read = PestOptions::read(Configs::options('{"patch": true, "canary": "smoke", "tests": ["tests", "spec/"]}'));

    expect($read instanceof PestOptions ? [$read->patching(), $read->tests()] : $read)
        ->toEqual([Patching::on(Group::named('smoke')), Paths::of(Path::of('tests'), Path::of('spec'))]);
});

it('opens a patched shard on mutation-canary unless the config names another group', function (): void {
    $read = PestOptions::read(Configs::options('{"patch": true}'));

    expect($read instanceof PestOptions ? $read->patching() : $read)
        ->toEqual(Patching::on(Group::named('mutation-canary')));
});

it('boots the tail\'s workers where the options say so under the patch, and never unpatched', function (): void {
    $booting = PestOptions::read(Configs::options('{"patch": true, "bootTail": true}'));
    $unpatched = PestOptions::read(Configs::options('{"patch": false, "bootTail": true}'));
    $unsaid = PestOptions::read(Configs::options('{"patch": true}'));

    expect(array_map(static fn(PestOptions|Invalid $read): bool => $read instanceof PestOptions && $read->patching()->bootsTail(), [$booting, $unpatched, $unsaid]))
        ->toBe([true, false, false])
        ->and(PestOptions::read(Configs::options('{"bootTail": "yes"}')))
        ->toEqual(Invalid::because(Problem::at('bootTail', 'expected true or false, got "yes"')));
});

it('caches in the warm workers under the patch unless the options turn it off, and never unpatched', function (): void {
    $caching = PestOptions::read(Configs::options('{"patch": true}'));
    $off = PestOptions::read(Configs::options('{"patch": true, "workerOpcache": false}'));
    $unpatched = PestOptions::read(Configs::options('{"patch": false, "workerOpcache": true}'));

    expect(array_map(static fn(PestOptions|Invalid $read): bool => $read instanceof PestOptions && $read->patching()->cachesInWorkers(), [$caching, $off, $unpatched]))
        ->toBe([true, false, false])
        ->and(PestOptions::read(Configs::options('{"workerOpcache": "yes"}')))
        ->toEqual(Invalid::because(Problem::at('workerOpcache', 'expected true or false, got "yes"')));
});

it('compiles schemata under the patch unless the options turn them off, and never unpatched', function (): void {
    $compiling = PestOptions::read(Configs::options('{"patch": true}'));
    $off = PestOptions::read(Configs::options('{"patch": true, "schemata": false}'));
    $unpatched = PestOptions::read(Configs::options('{"patch": false, "schemata": true}'));

    expect(array_map(static fn(PestOptions|Invalid $read): array => $read instanceof PestOptions ? $read->patching()->schemata() : [], [$compiling, $off, $unpatched]))
        ->toBe([['MUTATION_GATE_SCHEMATA' => '1', 'MUTATION_GATE_SWITCH_GUARD' => '1'], [], []])
        ->and(PestOptions::read(Configs::options('{"schemata": "yes"}')))
        ->toEqual(Invalid::because(Problem::at('schemata', 'expected true or false, got "yes"')));
});

it('boots mutants\' workers under the patch unless the options turn it off, and never unpatched', function (): void {
    $booting = PestOptions::read(Configs::options('{"patch": true}'));
    $off = PestOptions::read(Configs::options('{"patch": true, "bootMutants": false}'));
    $unpatched = PestOptions::read(Configs::options('{"patch": false, "bootMutants": true}'));

    expect(array_map(static fn(PestOptions|Invalid $read): bool => $read instanceof PestOptions && $read->patching()->bootsMutants(), [$booting, $off, $unpatched]))
        ->toBe([true, false, false])
        ->and(PestOptions::read(Configs::options('{"bootMutants": "yes"}')))
        ->toEqual(Invalid::because(Problem::at('bootMutants', 'expected true or false, got "yes"')));
});

it('splits a patched run\'s streams as the options say, and never unpatched or without schemata', function (): void {
    $variables = static fn(string $options): array => ($read = PestOptions::read(Configs::options($options))) instanceof PestOptions
        ? [$read->patching()->schemata(), $read->patching()->splitsStreams()]
        : [];

    expect($variables('{"patch": true, "splitStream": {"enabled": true, "children": 2, "changeCheck": false}}'))->toBe([[
        'MUTATION_GATE_SCHEMATA' => '1', 'MUTATION_GATE_SWITCH_GUARD' => '1',
        'MUTATION_GATE_SPLIT' => '1',
        'MUTATION_GATE_SPLIT_CHILDREN' => '2',
        'MUTATION_GATE_SPLIT_CHANGE_CHECK' => '0',
        'MUTATION_GATE_SPLIT_KILLERS_FIRST' => '1',
        'MUTATION_GATE_SPLIT_KILLER_STREAMS' => '0',
        'MUTATION_GATE_SPLIT_BOOT_ONCE' => '0',
        'MUTATION_GATE_SPLIT_RECONNECT' => '1',
        'MUTATION_GATE_SPLIT_JUDGING' => 'whole',
        'MUTATION_GATE_SPLIT_FALLBACK_OWN_RUN' => '1',
        'MUTATION_GATE_SPLIT_COVERING_TESTS_ONLY' => '1',
        'MUTATION_GATE_SPLIT_PARENT_DEADLINE' => '1',
        'MUTATION_GATE_SPLIT_DEADLINE_BACKOFF' => '2',
        'MUTATION_GATE_SPLIT_SLOWDOWN_CARRY' => 'shard',
        'MUTATION_GATE_SPLIT_FIRST_FORK' => 'cheapest',
        'MUTATION_GATE_SPLIT_PARTS_PER_PROCESS' => '4',
        'MUTATION_GATE_SPLIT_REACHABLE_ONLY' => '1',
        'MUTATION_GATE_SPLIT_EARLY_VERDICTS' => '1',
    ], true])
        ->and($variables('{"patch": true, "splitStream": {"enabled": true, "killersFirst": false, "killerStreams": true, "judging": "parted", "fallbackOwnRun": false, "coveringTestsOnly": false, "parentDeadline": false, "deadlineBackoff": 1.5, "slowdownCarry": "none", "firstFork": "every", "partsPerProcess": 1, "reachableOnly": false, "earlyVerdicts": false}}'))->toBe([[
            'MUTATION_GATE_SCHEMATA' => '1', 'MUTATION_GATE_SWITCH_GUARD' => '1',
            'MUTATION_GATE_SPLIT' => '1',
            'MUTATION_GATE_SPLIT_CHILDREN' => 'cores',
            'MUTATION_GATE_SPLIT_CHANGE_CHECK' => '1',
            'MUTATION_GATE_SPLIT_KILLERS_FIRST' => '0',
            'MUTATION_GATE_SPLIT_KILLER_STREAMS' => '1',
            'MUTATION_GATE_SPLIT_BOOT_ONCE' => '0',
            'MUTATION_GATE_SPLIT_RECONNECT' => '1',
            'MUTATION_GATE_SPLIT_JUDGING' => 'parted',
            'MUTATION_GATE_SPLIT_FALLBACK_OWN_RUN' => '0',
            'MUTATION_GATE_SPLIT_COVERING_TESTS_ONLY' => '0',
            'MUTATION_GATE_SPLIT_PARENT_DEADLINE' => '0',
            'MUTATION_GATE_SPLIT_DEADLINE_BACKOFF' => '1.5',
            'MUTATION_GATE_SPLIT_SLOWDOWN_CARRY' => 'none',
            'MUTATION_GATE_SPLIT_FIRST_FORK' => 'every',
            'MUTATION_GATE_SPLIT_PARTS_PER_PROCESS' => '1',
            'MUTATION_GATE_SPLIT_REACHABLE_ONLY' => '0',
            'MUTATION_GATE_SPLIT_EARLY_VERDICTS' => '0',
        ], true])
        ->and($variables('{"patch": true, "splitStream": {"enabled": false}}'))->toBe([['MUTATION_GATE_SCHEMATA' => '1', 'MUTATION_GATE_SWITCH_GUARD' => '1'], false])
        ->and($variables('{"patch": true}'))->toBe([['MUTATION_GATE_SCHEMATA' => '1', 'MUTATION_GATE_SWITCH_GUARD' => '1'], false])
        ->and($variables('{"patch": true, "schemata": false, "splitStream": {"enabled": true}}'))->toBe([[], false])
        ->and($variables('{"patch": false, "splitStream": {"enabled": true}}'))->toBe([[], false]);
});

it('refuses a splitStream option written as something else', function (string $options, Problem $problem): void {
    expect(PestOptions::read(Configs::options($options)))->toEqual(Invalid::because($problem));
})->with([
    'not an object' => ['{"splitStream": true}', fn(): Problem => Problem::at('splitStream', 'expected an object, got true')],
    'enabled' => ['{"splitStream": {"enabled": "yes"}}', fn(): Problem => Problem::at('splitStream.enabled', 'expected true or false, got "yes"')],
    'children' => ['{"splitStream": {"children": "two"}}', fn(): Problem => Problem::at('splitStream.children', 'expected a whole number, got "two"')],
    'changeCheck' => ['{"splitStream": {"changeCheck": 1}}', fn(): Problem => Problem::at('splitStream.changeCheck', 'expected true or false, got 1')],
    'killersFirst' => ['{"splitStream": {"killersFirst": 1}}', fn(): Problem => Problem::at('splitStream.killersFirst', 'expected true or false, got 1')],
    'killerStreams' => ['{"splitStream": {"killerStreams": "on"}}', fn(): Problem => Problem::at('splitStream.killerStreams', 'expected true or false, got "on"')],
    'fallbackOwnRun' => ['{"splitStream": {"fallbackOwnRun": "yes"}}', fn(): Problem => Problem::at('splitStream.fallbackOwnRun', 'expected true or false, got "yes"')],
    'coveringTestsOnly' => ['{"splitStream": {"coveringTestsOnly": "yes"}}', fn(): Problem => Problem::at('splitStream.coveringTestsOnly', 'expected true or false, got "yes"')],
    'parentDeadline' => ['{"splitStream": {"parentDeadline": "yes"}}', fn(): Problem => Problem::at('splitStream.parentDeadline', 'expected true or false, got "yes"')],
    'deadlineBackoff' => ['{"splitStream": {"deadlineBackoff": "twice"}}', fn(): Problem => Problem::at('splitStream.deadlineBackoff', 'expected a number, got "twice"')],
    'slowdownCarry' => ['{"splitStream": {"slowdownCarry": "far"}}', fn(): Problem => Problem::mismatch('splitStream.slowdownCarry', 'one of its values', '"far"')],
    'firstFork' => ['{"splitStream": {"firstFork": "dearest"}}', fn(): Problem => Problem::mismatch('splitStream.firstFork', 'one of its values', '"dearest"')],
    'reachableOnly' => ['{"splitStream": {"reachableOnly": "yes"}}', fn(): Problem => Problem::at('splitStream.reachableOnly', 'expected true or false, got "yes"')],
    'earlyVerdicts' => ['{"splitStream": {"earlyVerdicts": "yes"}}', fn(): Problem => Problem::at('splitStream.earlyVerdicts', 'expected true or false, got "yes"')],
    'partsPerProcess' => ['{"splitStream": {"partsPerProcess": "many"}}', fn(): Problem => Problem::mismatch('splitStream.partsPerProcess', 'a whole number', '"many"')],
    'judging' => ['{"splitStream": {"judging": "halved"}}', fn(): Problem => Problem::mismatch('splitStream.judging', 'one of its values', '"halved"')],
]);

it('reads the globs of pest.pcovKept, none where it lists none, and refuses one written as something else', function (): void {
    $kept = static function (string $options): mixed {
        $read = PestOptions::read(Configs::options($options));

        return $read instanceof PestOptions ? $read->patching()->steps()->pcovKept() : $read;
    };

    expect($kept('{"pcovKept": ["tests/Legacy/**", "src/Coverage/*.php"]}'))->toBe(['tests/Legacy/**', 'src/Coverage/*.php'])
        ->and($kept('{}'))->toBe([])
        ->and($kept('{"pcovKept": "tests/Legacy/**"}'))->toEqual(Invalid::because(Problem::at('pcovKept', 'expected a list of text, got "tests/Legacy/**"')));
});

it('stays unpatched when the config says so', function (): void {
    $read = PestOptions::read(Configs::options('{"patch": false, "canary": "smoke"}'));

    expect($read instanceof PestOptions ? $read->patching() : $read)->toEqual(Patching::off());
});

it('refuses each option written as something else', function (): void {
    expect(PestOptions::read(Configs::options('{"patch": "yes"}')))->toEqual(Invalid::because(
        Problem::at('patch', 'expected true or false, got "yes"'),
    ))->and(PestOptions::read(Configs::options('{"canary": 7}')))->toEqual(Invalid::because(
        Problem::at('canary', 'expected text, got 7'),
    ))->and(PestOptions::read(Configs::options('{"tests": "tests"}')))->toEqual(Invalid::because(
        Problem::at('tests', 'expected a list of paths, got "tests"'),
    ))->and(PestOptions::read(Configs::options('{"tests": [3]}')))->toEqual(Invalid::because(
        Problem::at('tests[0]', 'expected a path, got 3'),
    ))->and(PestOptions::read(Configs::options('{"timeout": "ten"}')))->toEqual(Invalid::because(
        Problem::at('timeout', 'expected a number, got "ten"'),
    ));
});

it('bridges the registered mutators the options name, none by default', function (): void {
    $read = PestOptions::read(Configs::options((string) json_encode(['mutators' => [PlusToMinus::class]])));
    $none = PestOptions::read(Options::none());

    expect($read instanceof PestOptions ? $read->bridges() : $read)
        ->toEqual(Bridges::to(Enabled::of(MutatorSet::of(PlusToMinus::class))))
        ->and($none instanceof PestOptions ? $none->bridges() : $none)->toEqual(new Bridges());
});

it('refuses every mutation run where the options name a class that is not a mutator, and a list of something else', function (): void {
    $read = PestOptions::read(Configs::options('{"mutators": ["stdClass"]}'));

    expect($read instanceof PestOptions ? $read->bridges() : $read)->toEqual(Bridges::refusing(
        CannotJudge::because('The pest runner cannot make mutants with stdClass, which is not a mutator.'),
    ))->and(PestOptions::read(Configs::options('{"mutators": "acme"}')))->toEqual(Invalid::because(
        Problem::at('mutators', 'expected a list of text, got "acme"'),
    ));
});

it('judges a preloaded mutant again in a fresh run unless the options say unjudged, and refuses any other value', function (): void {
    $preloaded = static fn(string $json): Preloaded|Invalid => ($read = PestOptions::read(Configs::options($json))) instanceof PestOptions
        ? $read->patching()->steps()->preloaded()
        : $read;

    expect([$preloaded('{}'), $preloaded('{"preloaded": "unjudged"}'), $preloaded('{"patch": true, "preloaded": "fresh"}')])
        ->toBe([Preloaded::Fresh, Preloaded::Unjudged, Preloaded::Fresh])
        ->and($preloaded('{"preloaded": "skip"}'))->toEqual(Invalid::because(Problem::mismatch('preloaded', 'one of its values', '"skip"')));
});

it('counts no line a test\'s processes run unless the options say counted, and refuses any other value', function (): void {
    $counting = static fn(string $json): ChildCoverage|Invalid => ($read = PestOptions::read(Configs::options($json))) instanceof PestOptions
        ? $read->patching()->steps()->childCoverage()
        : $read;

    expect([$counting('{}'), $counting('{"childCoverage": "counted"}'), $counting('{"patch": true, "childCoverage": "off"}')])
        ->toBe([ChildCoverage::Off, ChildCoverage::Counted, ChildCoverage::Off])
        ->and($counting('{"childCoverage": "all"}'))->toEqual(Invalid::because(Problem::mismatch('childCoverage', 'one of its values', '"all"')));
});

it('keeps a shard\'s chunk workers only where the options say bootChunks, whatever else they say', function (): void {
    $keeping = static fn(string $json): bool|Invalid => ($read = PestOptions::read(Configs::options($json))) instanceof PestOptions
        ? $read->patching()->steps()->bootsChunks()
        : $read;

    expect([$keeping('{"bootChunks": true}'), $keeping('{"patch": true, "bootChunks": true}'), $keeping('{}'), $keeping('{"bootChunks": false}')])
        ->toBe([true, true, false, false]);
});

it('serves a mutant to the processes its tests start unless the options say off, and refuses any other value', function (): void {
    $children = static fn(string $json): ChildProcesses|Invalid => ($read = PestOptions::read(Configs::options($json))) instanceof PestOptions
        ? $read->patching()->steps()->childProcesses()
        : $read;

    expect([$children('{}'), $children('{"childProcesses": "off"}'), $children('{"patch": true, "childProcesses": "serve"}')])
        ->toBe([ChildProcesses::Serve, ChildProcesses::Off, ChildProcesses::Serve])
        ->and($children('{"childProcesses": "some"}'))->toEqual(Invalid::because(Problem::mismatch('childProcesses', 'one of its values', '"some"')));
});

it('refuses a step of Pest\'s turned on or off as something else', function (): void {
    expect(PestOptions::read(Configs::options('{"trials": "yes"}')))
        ->toEqual(Invalid::because(Problem::at('trials', 'expected true or false, got "yes"')));
});
