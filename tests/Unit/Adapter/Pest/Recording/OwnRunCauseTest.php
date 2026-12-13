<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\Recording\OwnRunCause;

it('says of the mutants each cause left why the streams left them', function (OwnRunCause $cause, string $said): void {
    expect($cause->said())->toBe($said);
})->with([
    'touched shared' => [OwnRunCause::TouchedShared, 'their killing test touched what a child shares with its parent'],
    'unserved' => [OwnRunCause::Unserved, 'their file loaded before its schema was served'],
    'not passed' => [OwnRunCause::NotPassed, 'a covering test did not pass in the parent'],
    'forked nothing' => [OwnRunCause::Fallback, 'a covering test forked nothing'],
    'lost' => [OwnRunCause::Lost, 'a child ended without writing how it came out'],
]);
