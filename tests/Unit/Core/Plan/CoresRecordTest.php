<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Format\Node;
use NightWorksIO\MutationGate\Core\Format\NotInShape;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Plan\CoresRecord;
use NightWorksIO\MutationGate\Core\Runner\ProcessCount;

it('writes the cores of a machine and reads them back, one core included, and writes nothing where none is told', function (): void {
    expect(CoresRecord::of(ProcessCount::of(1)))->toBe(['machineCores' => 1])
        ->and(CoresRecord::of(NotGiven::value()))->toBe([])
        ->and(CoresRecord::read(Node::decode('{"machineCores": 1}')))->toEqual(ProcessCount::of(1))
        ->and(CoresRecord::read(Node::decode('{"machineCores": 8}')))->toEqual(ProcessCount::of(8))
        ->and(CoresRecord::read(Node::decode('{}')))->toBeInstanceOf(NotGiven::class);
});

it('refuses a count of no cores', function (): void {
    expect(static fn(): ProcessCount|NotGiven => CoresRecord::read(Node::decode('{"machineCores": 0}')))
        ->toThrow(NotInShape::class);
});
