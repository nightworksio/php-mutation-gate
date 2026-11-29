<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Verdict\HeldTo;

it('holds the floors a command names, or a pull request\'s trees and new code, its new code alone where the config says so, and any other run\'s trees', function (): void {
    expect(HeldTo::named(HeldTo::NewCode, proposed: true))->toBe(HeldTo::NewCode)
        ->and(HeldTo::named(HeldTo::TreesAndNewCode, proposed: false))->toBe(HeldTo::TreesAndNewCode)
        ->and(HeldTo::named(NotGiven::value(), proposed: true))->toBe(HeldTo::TreesAndNewCode)
        ->and(HeldTo::named(NotGiven::value(), proposed: false))->toBe(HeldTo::Trees)
        ->and(HeldTo::named(NotGiven::value(), proposed: true, newCodeAlone: true))->toBe(HeldTo::NewCode)
        ->and(HeldTo::named(NotGiven::value(), proposed: false, newCodeAlone: true))->toBe(HeldTo::Trees)
        ->and(HeldTo::named(HeldTo::TreesAndNewCode, proposed: true, newCodeAlone: true))->toBe(HeldTo::TreesAndNewCode);
});

it('holds trees, new code, or both, with the security sets beside the trees, the security sets alone, or nothing', function (): void {
    expect(array_map(
        static fn(HeldTo $heldTo): array => [$heldTo->holdsTrees(), $heldTo->holdsNewCode(), $heldTo->holdsSecurity()],
        HeldTo::cases(),
    ))->toBe([[true, false, true], [true, true, true], [false, true, false], [false, false, true], [false, false, false]]);
});
