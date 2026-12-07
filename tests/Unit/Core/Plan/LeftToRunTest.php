<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Cost\CostBasis;
use NightWorksIO\MutationGate\Core\Cost\Estimated;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Plan\LeftToRun;
use NightWorksIO\MutationGate\Core\Plan\Weighed;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Tree\Package;
use NightWorksIO\MutationGate\Core\Unit\Unit;

$weighed = static fn(string $unit): Weighed => Weighed::of(
    Unit::file(Path::of($unit)),
    Package::at(Path::root()),
    Estimated::of(Seconds::of(12.0), CostBasis::Learned),
);

it('weighs a unit at the share its mutants left to run are of all of them, on the same basis', function () use ($weighed): void {
    $left = LeftToRun::whole()->with(Path::of('src/Money.php'), 1, 4);
    $money = $left->weighing($weighed('src/Money.php'));

    expect($money->cost())->toEqual(Seconds::of(3.0))
        ->and($money->estimated()->basis())->toBe(CostBasis::Learned)
        ->and($money->unit()->path()->value())->toBe('src/Money.php');
});

it('weighs a unit it names nothing of whole', function () use ($weighed): void {
    $unit = $weighed('src/Wallet.php');

    expect(LeftToRun::whole()->weighing($unit))->toBe($unit)
        ->and(LeftToRun::whole()->with(Path::of('src/Money.php'), 1, 4)->weighing($unit))->toBe($unit);
});

it('weighs a unit whole that runs every one of its mutants, more than it has, or none', function (int $run, int $all) use ($weighed): void {
    $unit = $weighed('src/Money.php');

    expect(LeftToRun::whole()->with(Path::of('src/Money.php'), $run, $all)->weighing($unit))->toBe($unit);
})->with([
    'every mutant' => [4, 4],
    'more than it has' => [5, 4],
    'none' => [0, 4],
    'fewer than none' => [-1, 4],
]);

it('keeps the newest share it is told of a unit, and every other unit\'s', function () use ($weighed): void {
    $left = LeftToRun::whole()
        ->with(Path::of('src/Money.php'), 1, 4)
        ->with(Path::of('src/Wallet.php'), 1, 2)
        ->with(Path::of('src/Money.php'), 3, 4);

    expect($left->weighing($weighed('src/Money.php'))->cost())->toEqual(Seconds::of(9.0))
        ->and($left->weighing($weighed('src/Wallet.php'))->cost())->toEqual(Seconds::of(6.0));
});
