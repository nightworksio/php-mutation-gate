<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\Recording\RecordLine;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\StreamCounts;
use NightWorksIO\MutationGate\Core\Verdict\Warning;
use NightWorksIO\MutationGate\Core\Verdict\Warnings;

it('sums the mutants left for runs of their own by cause, keeping the order causes first came in', function (): void {
    $counts = StreamCounts::none()->withOwnRuns('lost', 1)->withOwnRuns('forked-nothing', 2)->withOwnRuns('lost', 3);

    expect($counts->ownRuns())->toBe(['lost' => 4, 'forked-nothing' => 2]);
});

it('keeps its forks\' states beside the mutants it left, whichever came first', function (): void {
    $counts = StreamCounts::none()->withOwnRuns('lost', 1)->withForkStates(5, 2);

    expect([$counts->forks(), $counts->alike(), $counts->ownRuns()])->toBe([5, 2, ['lost' => 1]]);
});

it('warns of its forks\' states and notes the mutants left by cause, naming a cause it does not know as written', function (): void {
    $counts = StreamCounts::none()->withForkStates(4, 3)->withOwnRuns('touched-shared', 2)->withOwnRuns('elsewhere', 1);

    expect($counts->warnings())->toEqual(Warnings::of(
        Warning::that("Split streams read the state 4 forks left in parent and child;\n3 of them found it alike, so the fork changed nothing the call returned or held (outbreak.forkStates)."),
        Warning::noting('Split streams left 3 mutants for runs of their own: 2 because their killing test touched what a child shares with its parent; 1 because elsewhere.'),
    ));
});

it('says nothing, and records no line, where it counted nothing', function (): void {
    expect(StreamCounts::none()->warnings())->toEqual(Warnings::none())
        ->and(RecordLine::counts(StreamCounts::none()))->toBe('');
});

it('records a line of its forks\' states from the first fork that read them', function (): void {
    expect(json_decode(RecordLine::counts(StreamCounts::none()->withForkStates(1, 0)), associative: true))
        ->toBe(['event' => 'fork-states', 'count' => 1, 'alike' => 0]);
});
