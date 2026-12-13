<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Plan\Shard;
use NightWorksIO\MutationGate\Core\Plan\ShardId;
use NightWorksIO\MutationGate\Core\Plan\StreamWall;
use NightWorksIO\MutationGate\Core\Test\TestPart;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Tree\Package;
use NightWorksIO\MutationGate\Core\Unit\Unit;
use NightWorksIO\MutationGate\Core\Unit\Units;

it('expects a shard to take its cost as its wall time, whole or one part of the test files', function (int $processes, float $passTwo): void {
    $shard = Shard::of(ShardId::of(14), Package::at(Path::root()), Units::of(Unit::file(Path::of('src/A.php'))), Seconds::of(3456.0), 'src');
    $streams = StreamWall::of($processes, $passTwo);

    expect($streams->ofShard($shard))->toEqual(Seconds::of(3456.0))
        ->and($streams->ofShard($shard->inPart(TestPart::of(14, 20))))->toEqual(Seconds::of(3456.0));
})->with([
    'four processes' => [4, 1.0],
    'a second pass half as long' => [4, 0.5],
    'a measured factor of none' => [4, 0.0],
    'one process' => [1, 1.0],
]);

it('scales a second pass by no factor below nothing', function (): void {
    expect(StreamWall::of(2, -0.5)->second(10.0))->toBe(0.0)
        ->and(StreamWall::of(2, 0.5)->second(10.0))->toBe(2.5);
});
