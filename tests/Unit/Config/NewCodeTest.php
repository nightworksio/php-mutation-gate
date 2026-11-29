<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Config\Gate;
use NightWorksIO\MutationGate\Config\NewCode;
use NightWorksIO\MutationGate\Tests\Support\Configs;

it('sets newCode.alone from the builder, either way', function (): void {
    expect(Configs::written(Gate::configure()->with(NewCode::heldAlone())))->toBe(['newCode' => ['alone' => true]])
        ->and(Configs::written(Gate::configure()->with(NewCode::heldWithTheTrees())))->toBe(['newCode' => ['alone' => false]]);
});
