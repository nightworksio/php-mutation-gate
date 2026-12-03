<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Plan\ShardOverhead;
use NightWorksIO\MutationGate\Core\Time\Seconds;

it('charges each shard its setup and the whole opening run, unless the shards of a cut share it', function (): void {
    $overhead = ShardOverhead::of(Seconds::of(100.0))->opening(Seconds::of(2000.0))->opening(Seconds::of(400.0));
    $shared = $overhead->sharedOut();

    expect([$overhead->at(1), $overhead->at(8), $overhead->fixed(), $overhead->shared(), $overhead->own(), $overhead->whole()])
        ->toBe([2500.0, 2500.0, 2500.0, 0.0, 2400.0, 2500.0])
        ->and([$shared->at(1), $shared->at(8), $shared->at(0), $shared->fixed(), $shared->shared(), $shared->own(), $shared->whole()])
        ->toBe([2500.0, 400.0, 2500.0, 100.0, 2400.0, 0.0, 2500.0]);
});
