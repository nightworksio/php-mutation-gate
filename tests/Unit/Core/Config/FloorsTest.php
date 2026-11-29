<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Config\Floors;
use NightWorksIO\MutationGate\Core\Config\Layer;
use NightWorksIO\MutationGate\Core\Config\ProjectRoot;
use NightWorksIO\MutationGate\Core\Score\Floor;
use NightWorksIO\MutationGate\Tests\Support\Configs;

it('reads newCode.alone, false where it is not set, a later layer laid over an earlier one', function (): void {
    $floors = static fn(array $config): Floors => Configs::settings(['runner' => 'phpunit', ...$config])->floors();

    expect($floors([])->holdsNewCodeAlone())->toBeFalse()
        ->and($floors(['newCode' => ['alone' => true]])->holdsNewCodeAlone())->toBeTrue()
        ->and($floors(['newCode' => ['alone' => false]])->holdsNewCodeAlone())->toBeFalse()
        ->and($floors(['newCode' => ['floor' => 80, 'alone' => true]])->newCode())->toEqual(Floor::of(80))
        ->and($floors(['newCode' => ['alone' => true], 'contexts' => ['local' => ['newCode' => ['alone' => false]]]])->holdsNewCodeAlone())
        ->toBeTrue()
        ->and(Floors::of(newCodeAlone: true)->over(Floors::of())->holdsNewCodeAlone())->toBeTrue()
        ->and(Floors::of(newCodeAlone: true)->over(Floors::of(newCodeAlone: false))->holdsNewCodeAlone())->toBeFalse()
        ->and(Floors::of()->over(Floors::of(newCodeAlone: true))->holdsNewCodeAlone())->toBeTrue();
})->group('holds:src/Core/Config/Floors.php');

it('writes newCode.alone, and the builder call for it, only where it is set', function (): void {
    $layer = static fn(Floors $floors): Layer => Layer::of($floors);
    $on = $layer(Floors::of(newCodeAlone: true));
    $off = $layer(Floors::of(newCodeAlone: false));
    $unset = $layer(Floors::of(newCode: Floor::of(90)));

    expect($on->written(ProjectRoot::origin())->line())->toBe('{"newCode":{"alone":true}}')
        ->and($on->php(ProjectRoot::origin())->code())->toContain('NewCode::heldAlone()')
        ->and($on->php(ProjectRoot::origin())->code())->not->toContain('NewCode::heldWithTheTrees()')
        ->and($off->written(ProjectRoot::origin())->line())->toBe('{"newCode":{"alone":false}}')
        ->and($off->php(ProjectRoot::origin())->code())->toContain('NewCode::heldWithTheTrees()')
        ->and($off->php(ProjectRoot::origin())->code())->not->toContain('NewCode::heldAlone()')
        ->and($unset->written(ProjectRoot::origin())->line())->toBe('{"newCode":{"floor":90}}')
        ->and($unset->php(ProjectRoot::origin())->code())->not->toContain('NewCode::');
})->group('holds:src/Core/Config/Floors.php');
