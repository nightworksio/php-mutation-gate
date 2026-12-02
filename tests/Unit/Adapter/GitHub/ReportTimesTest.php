<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\GitHub\ReportTimes;
use NightWorksIO\MutationGate\Core\Time\Seconds;

it('is due at once, and then every so long after the report before, not after it was left', function (): void {
    $times = ReportTimes::startedAt(100.0, Seconds::of(30.0));
    $once = $times->reported();
    $twice = $once->reported();

    expect([$times->isDue(100.0), $times->isDue(99.9)])->toBe([true, false])
        ->and([$once->isDue(129.9), $once->isDue(130.0), $once->isDue(500.0)])->toBe([false, true, true])
        ->and([$twice->isDue(159.9), $twice->isDue(160.0)])->toBe([false, true]);
});

it('says how long the reporter has run, from when it started, whatever it has reported', function (): void {
    $times = ReportTimes::startedAt(100.0, Seconds::of(30.0));

    expect($times->since(100.0))->toEqual(Seconds::of(0.0))
        ->and($times->since(142.5))->toEqual(Seconds::of(42.5))
        ->and($times->reported()->reported()->since(142.5))->toEqual(Seconds::of(42.5));
});

it('sleeps no longer than it reports every, nor than a second', function (): void {
    expect(ReportTimes::startedAt(0.0, Seconds::of(0.3))->nap())->toEqual(Seconds::of(0.3))
        ->and(ReportTimes::startedAt(0.0, Seconds::of(30.0))->nap())->toEqual(Seconds::of(1.0))
        ->and(ReportTimes::startedAt(0.0, Seconds::of(30.0))->nap()->microseconds())->toBe(1_000_000);
});
