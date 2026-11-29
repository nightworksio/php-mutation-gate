<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Cli\Flow\Controlled;
use NightWorksIO\MutationGate\Cli\Flow\Controlling;
use NightWorksIO\MutationGate\Cli\Flow\PartedRuns;
use NightWorksIO\MutationGate\Cli\Flow\StepsOverlap;
use NightWorksIO\MutationGate\Cli\Flow\Stopwatch;
use NightWorksIO\MutationGate\Cli\Flow\TimeLeft;
use NightWorksIO\MutationGate\Core\Control\ControlRuns;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Hold\HeldCovered;
use NightWorksIO\MutationGate\Core\Mutant\Evidences;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Runner\Forking;
use NightWorksIO\MutationGate\Core\Runner\MutationRequest;
use NightWorksIO\MutationGate\Core\Runner\PendingControls;
use NightWorksIO\MutationGate\Core\Runner\Pool;
use NightWorksIO\MutationGate\Core\Test\WholeSuite;
use NightWorksIO\MutationGate\Core\Time\Unlimited;
use NightWorksIO\MutationGate\Tests\Support\Configs;
use NightWorksIO\MutationGate\Tests\Support\Flows;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\TickingClock;

afterEach(function (): void {
    Scratch::sweep();
});

it('controls kills where controls.kills is on and no split stream judges the mutants', function (): void {
    $split = ['runner' => 'pest', 'pest' => ['patch' => true], 'splitStream' => ['enabled' => true]];

    expect(Controlling::controlsKills(Configs::settings(['runner' => 'phpunit'])))->toBeTrue()
        ->and(Controlling::controlsKills(Configs::settings(['runner' => 'phpunit', 'controls' => ['kills' => false]])))->toBeFalse()
        ->and(Controlling::controlsKills(Configs::settings(['runner' => 'pest', 'pest' => ['patch' => true]])))->toBeTrue()
        ->and(Controlling::controlsKills(Configs::settings($split)))->toBe(! Forking::isAvailable());
});

it('bounds a kill\'s control by timeouts.controlMost in place of timeouts.most', function (): void {
    $settings = Configs::settings(['runner' => 'phpunit', 'timeouts' => ['controlMost' => 777]]);

    expect(Controlling::killBounds($settings, Pool::single())->most()->seconds())->toBe(777.0);
});

it('stops the controls started beside the survivors where no mutant asks for one after all', function (): void {
    $project = Flows::project();
    $adapters = Flows::adapters($project);
    $settings = Flows::settings();
    $clock = new TickingClock('2026-09-30T12:00:00+00:00', 2);
    $stopwatch = new Stopwatch($clock, $clock->now());
    $request = MutationRequest::of(Paths::of(Path::of('src/Money.php')), WholeSuite::tests());
    $stopped = 0;
    $pending = PendingControls::taking(
        static fn(): ControlRuns => ControlRuns::none(),
        static function () use (&$stopped): void {
            $stopped++;
        },
    );
    $controlling = new Controlling(
        $adapters,
        $settings,
        new TimeLeft(Unlimited::time(), $clock),
        $stopwatch,
        Flows::map(),
        HeldCovered::none(),
        new PartedRuns($adapters, $settings, Flows::map(), HeldCovered::none()),
    );

    $controlled = $controlling->controlled(
        Mutants::none(),
        $request,
        Evidences::none(),
        StepsOverlap::started($pending, $stopwatch->now(), 1, $request),
    );

    expect($controlled)->toBeInstanceOf(Controlled::class)
        ->and($stopped)->toBe(1);
});
