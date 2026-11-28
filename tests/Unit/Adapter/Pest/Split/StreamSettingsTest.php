<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\GateVariable;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamPace;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamSettings;
use NightWorksIO\MutationGate\Core\Config\FirstFork;
use NightWorksIO\MutationGate\Core\Config\SlowdownCarry;
use NightWorksIO\MutationGate\Core\Config\StreamChildren;
use NightWorksIO\MutationGate\Core\Config\StreamJudging;
use NightWorksIO\MutationGate\Core\Test\TestPart;

afterEach(function (): void {
    foreach ([GateVariable::Split, GateVariable::SplitChildren, GateVariable::SplitChangeCheck, GateVariable::SplitKillersFirst, GateVariable::SplitKillerStreams, GateVariable::SplitPart, GateVariable::SplitJudging, GateVariable::SplitFallbackOwnRun, GateVariable::SplitCoveringTestsOnly] as $variable) {
        putenv($variable->value);
    }
});

it('tells a run nothing where it does not split its streams', function (): void {
    expect(StreamSettings::off()->variables())->toBe([])
        ->and(StreamSettings::of(enabled: false, children: 3, changeCheck: true, killersFirst: true)->variables())->toBe([]);
});

it('tells a run that splits its streams how, at least one child at once', function (): void {
    expect(StreamSettings::of(enabled: true, children: 3, changeCheck: false, killersFirst: true)->variables())->toBe([
        'MUTATION_GATE_SPLIT' => '1',
        'MUTATION_GATE_SPLIT_CHILDREN' => '3',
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
    ])->and(StreamSettings::of(enabled: true, children: 0, changeCheck: true, killersFirst: false, judging: StreamJudging::Parted, fallbackOwnRun: false, coveringOnly: false, pace: new StreamPace(on: false, backoff: 3.0, carry: SlowdownCarry::Run, firstFork: FirstFork::Every, partsPerProcess: 2, reachableOnly: false, earlyVerdicts: false))->variables())->toBe([
        'MUTATION_GATE_SPLIT' => '1',
        'MUTATION_GATE_SPLIT_CHILDREN' => '1',
        'MUTATION_GATE_SPLIT_CHANGE_CHECK' => '1',
        'MUTATION_GATE_SPLIT_KILLERS_FIRST' => '0',
        'MUTATION_GATE_SPLIT_KILLER_STREAMS' => '0',
        'MUTATION_GATE_SPLIT_BOOT_ONCE' => '0',
        'MUTATION_GATE_SPLIT_RECONNECT' => '1',
        'MUTATION_GATE_SPLIT_JUDGING' => 'parted',
        'MUTATION_GATE_SPLIT_FALLBACK_OWN_RUN' => '0',
        'MUTATION_GATE_SPLIT_COVERING_TESTS_ONLY' => '0',
        'MUTATION_GATE_SPLIT_PARENT_DEADLINE' => '0',
        'MUTATION_GATE_SPLIT_DEADLINE_BACKOFF' => '3',
        'MUTATION_GATE_SPLIT_SLOWDOWN_CARRY' => 'run',
        'MUTATION_GATE_SPLIT_FIRST_FORK' => 'every',
        'MUTATION_GATE_SPLIT_PARTS_PER_PROCESS' => '2',
        'MUTATION_GATE_SPLIT_REACHABLE_ONLY' => '0',
        'MUTATION_GATE_SPLIT_EARLY_VERDICTS' => '0',
    ]);
});

it('reads back what it told a run', function (): void {
    foreach (StreamSettings::of(enabled: true, children: 4, changeCheck: false, killersFirst: false, judging: StreamJudging::Parted, fallbackOwnRun: false, coveringOnly: false, pace: new StreamPace(on: false, backoff: 3.0, carry: SlowdownCarry::Run, firstFork: FirstFork::Every, partsPerProcess: 2, reachableOnly: false, earlyVerdicts: false))->variables() as $name => $value) {
        putenv(sprintf('%s=%s', $name, $value));
    }

    $read = StreamSettings::fromEnvironment();

    expect([$read->isOn(), $read->children(), $read->checksChanges(), $read->killersFirst(), $read->judging(), $read->fallsBackToOwnRuns(), $read->selectsCoveringTests(), $read->pace()->on, $read->pace()->backoff, $read->pace()->carry, $read->pace()->firstFork, $read->pace()->partsPerProcess, $read->pace()->reachableOnly, $read->pace()->earlyVerdicts])
        ->toBe([true, 4, false, false, StreamJudging::Parted, false, false, false, 3.0, SlowdownCarry::Run, FirstFork::Every, 2, false, false]);
});

it('splits nothing where it is not enabled, whatever else it is given', function (): void {
    expect(StreamSettings::of(enabled: false, children: StreamChildren::Cores, changeCheck: false, killersFirst: false))
        ->toEqual(StreamSettings::off());
});

it('tells a run to share the cores among its streams, and reads it back', function (): void {
    $told = StreamSettings::of(enabled: true, children: StreamChildren::Cores, changeCheck: true, killersFirst: true)->variables();

    foreach ($told as $name => $value) {
        putenv(sprintf('%s=%s', $name, $value));
    }

    expect($told['MUTATION_GATE_SPLIT_CHILDREN'])->toBe('cores')
        ->and(StreamSettings::fromEnvironment()->children())->toBe(StreamChildren::Cores);
});

it('reads a run told nothing as one that does not split, checking changes and killers first', function (): void {
    $read = StreamSettings::fromEnvironment();

    expect([$read->isOn(), $read->children(), $read->checksChanges(), $read->killersFirst()])
        ->toBe([false, 1, true, true]);
});

it('forks each mutant first at its likely killer where told to, and only where a stream forks', function (bool $killersFirst, bool $forks, bool $first): void {
    $settings = StreamSettings::of(enabled: true, children: 2, changeCheck: true, killersFirst: $killersFirst);

    expect($settings->forksAtKillersFirst($forks))->toBe($first);
})->with([
    'told to, forking' => [true, true, true],
    'told to, no fork' => [true, false, false],
    'not told to, forking' => [false, true, false],
    'neither' => [false, false, false],
]);

it('streams only killers in a first pass where told to and forking killers first, and reads it back', function (bool $killersFirst, bool $streams): void {
    $told = StreamSettings::of(enabled: true, children: 1, changeCheck: true, killersFirst: $killersFirst, killerStreams: true);

    foreach ($told->variables() as $name => $value) {
        putenv(sprintf('%s=%s', $name, $value));
    }

    expect($told->variables()['MUTATION_GATE_SPLIT_KILLER_STREAMS'])->toBe('1')
        ->and($told->streamsKillers())->toBe($streams)
        ->and(StreamSettings::fromEnvironment()->streamsKillers())->toBe($streams)
        ->and(StreamSettings::of(enabled: true, children: 1, changeCheck: true, killersFirst: true)->streamsKillers())->toBeFalse();
})->with([
    'killers first' => [true, true],
    'every test alike' => [false, false],
]);

it('reads a child count that is no number, or under one, as one', function (string $children): void {
    putenv(sprintf('%s=%s', GateVariable::SplitChildren->value, $children));

    expect(StreamSettings::fromEnvironment()->children())->toBe(1);
})->with(['many', '0', '-2']);

it('reads back the part it told a run, and every test file where it told none there is', function (string $told, TestPart $part): void {
    putenv(sprintf('%s=%s', GateVariable::SplitPart->value, $told));

    expect(StreamSettings::fromEnvironment()->part())->toEqual($part);
})->with([
    'a part' => ['2/3', fn(): TestPart => TestPart::of(2, 3)],
    'the last part' => ['3/3', fn(): TestPart => TestPart::of(3, 3)],
    'past the last part' => ['4/3', fn(): TestPart => TestPart::whole()],
    'part nought' => ['0/3', fn(): TestPart => TestPart::whole()],
    'no count' => ['2', fn(): TestPart => TestPart::whole()],
    'no number' => ['two/three', fn(): TestPart => TestPart::whole()],
]);

it('reads a run told no part as judged by every test file', function (): void {
    expect(StreamSettings::fromEnvironment()->part())->toEqual(TestPart::whole())
        ->and(StreamSettings::off()->part())->toEqual(TestPart::whole());
});

it('judges each mutant whole where the gate names no judging it knows', function (): void {
    putenv('MUTATION_GATE_SPLIT_JUDGING=sideways');

    expect(StreamSettings::fromEnvironment()->judging())->toBe(StreamJudging::Whole)
        ->and(StreamSettings::off()->judging())->toBe(StreamJudging::Whole);
});
