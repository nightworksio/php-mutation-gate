<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Cost\Route;
use NightWorksIO\MutationGate\Core\Cost\ShardSpend;
use NightWorksIO\MutationGate\Core\Cost\Step;
use NightWorksIO\MutationGate\Core\Cost\StepTime;
use NightWorksIO\MutationGate\Core\Cost\StepTimes;
use NightWorksIO\MutationGate\Core\Runner\ProcessCount;
use NightWorksIO\MutationGate\Core\Time\Seconds;

/** A shard whose mutation step took this long, with passes of split streams of these lengths within it. */
function shardSpending(float $mutation, float $first, float $second): ShardSpend
{
    $took = static fn(Step $step, float $seconds): StepTime => StepTime::of($step, Seconds::of(0.0), Seconds::of($seconds));

    return ShardSpend::of(
        Seconds::of(100.0),
        StepTimes::of($took(Step::Mutation, $mutation), $took(Step::FirstPass, $first), $took(Step::SecondPass, $second)),
        ProcessCount::of(4),
        2,
    );
}

it('spends in its own runs its mutation steps less the passes within them, and never less than nothing', function (float $mutation, float $first, float $second, float $own): void {
    expect(shardSpending($mutation, $first, $second)->in(Route::OwnRun))->toEqual(Seconds::of($own));
})->with([
    'more than the passes' => [80.0, 30.0, 20.0, 30.0],
    'half a second more' => [50.5, 30.0, 20.0, 0.5],
    'as long as the passes' => [50.0, 30.0, 20.0, 0.0],
    'half a second less' => [49.5, 30.0, 20.0, 0.0],
    'far less' => [10.0, 30.0, 20.0, 0.0],
]);

it('spends in a pass what the steps of that pass took, and says its seconds, cores and shares', function (): void {
    $shard = shardSpending(80.0, 30.0, 20.0);

    expect([$shard->in(Route::StreamFirstPass)->seconds(), $shard->in(Route::StreamSecondPass)->seconds()])->toBe([30.0, 20.0])
        ->and([$shard->seconds()->seconds(), $shard->shares()])->toBe([100.0, 2])
        ->and($shard->cores())->toEqual(ProcessCount::of(4));
});
