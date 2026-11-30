<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Cost\Route;
use NightWorksIO\MutationGate\Core\Cost\RouteCost;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Time\Seconds;

it('shares a route\'s core-seconds over the mutants it brought to their verdict, and names none where it brought none', function (): void {
    expect(RouteCost::of(Route::OwnRun, 4, Seconds::of(8.0), Seconds::of(20.0))->perMutant())->toEqual(Seconds::of(5.0))
        ->and(RouteCost::of(Route::OwnRun, 1, Seconds::of(8.0), Seconds::of(20.0))->perMutant())->toEqual(Seconds::of(20.0))
        ->and(RouteCost::of(Route::FreshRun, 0, Seconds::of(8.0), Seconds::of(20.0))->perMutant())->toBeInstanceOf(NotGiven::class);
});
