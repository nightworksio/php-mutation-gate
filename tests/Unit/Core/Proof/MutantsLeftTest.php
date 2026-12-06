<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Proof\MutantsLeft;

it('counts the mutants a record does not hold, and none where the count is below none', function (): void {
    expect(MutantsLeft::of(3)->count())->toBe(3)
        ->and(MutantsLeft::of(0)->count())->toBe(0)
        ->and(MutantsLeft::of(-2)->count())->toBe(0)
        ->and(MutantsLeft::none()->count())->toBe(0);
});
