<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\ChildRecording;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\NamedToChildren;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\Off;
use NightWorksIO\MutationGate\Tests\Support\GateEnvironment;
use NightWorksIO\MutationGate\Tests\Support\PhpUnitEvents;
use PHPUnit\Event\Facade;

$named = getenv(ChildRecording::TEST);

beforeEach(function (): void {
    GateEnvironment::clear();
});

afterEach(function () use ($named): void {
    putenv(is_string($named) ? sprintf('%s=%s', ChildRecording::TEST, $named) : ChildRecording::TEST);
    GateEnvironment::restore();
});

it('names no test unless the adapter counts the lines of a test\'s processes and PHPUnit still takes subscribers', function (): void {
    $sealed = new Facade();
    $sealed->seal();

    expect(NamedToChildren::listening(lines: false, events: new Facade()))->toBe(Off::NamingToChildren)
        ->and(NamedToChildren::listening('', new Facade()))->toBe(Off::NamingToChildren)
        ->and(NamedToChildren::listening('/nowhere/lines', $sealed))->toBe(Off::NamingToChildren)
        ->and(NamedToChildren::fromEnvironment())->toBe(Off::NamingToChildren);
});

it('names the running test to the processes it starts from its preparation to its end, and none after', function (): void {
    $events = new Facade();
    NamedToChildren::listening('/nowhere/lines', $events);
    PhpUnitEvents::started($events);
    $during = getenv(ChildRecording::TEST);
    PhpUnitEvents::finished($events);

    expect($during)->toBe(PhpUnitEvents::runningId())
        ->and(getenv(ChildRecording::TEST))->toBeFalse();
});
