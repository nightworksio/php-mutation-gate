<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Proof\Passed;
use NightWorksIO\MutationGate\Core\Proof\PassedRecord;

it('lists the units a pass took from its own scope, one unit included, and lists none where it took none', function (): void {
    $passed = Passed::of(Revision::ref('206b4e0'), 'mutation / verdict', 1);
    $one = PassedRecord::of($passed->takingOwnScope(Paths::of(Path::of('src/Money.php'))));
    $two = PassedRecord::of($passed->takingOwnScope(Paths::of(Path::of('src/Money.php'), Path::of('src/Price.php'))));

    expect($one['ownScopeUnits'] ?? [])->toBe(['src/Money.php'])
        ->and($two['ownScopeUnits'] ?? [])->toBe(['src/Money.php', 'src/Price.php'])
        ->and(array_key_exists('ownScopeUnits', PassedRecord::of($passed->takingOwnScope(Paths::none()))))->toBeFalse()
        ->and(array_key_exists('ownScopeUnits', PassedRecord::of($passed)))->toBeFalse();
});
