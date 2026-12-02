<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Process\Forked;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Runner\Forking;

it('gives the child a fork made, in the gate\'s process and in the child\'s own', function (int $made): void {
    expect(Forked::child(forks: true, fork: static fn(): int => $made))->toBe($made);
})->with([4_321, 1, 0]);

it('gives no child where the fork failed', function (): void {
    expect(Forked::child(forks: true, fork: static fn(): int => -1))->toBeInstanceOf(NotGiven::class);
});

it('forks nothing, and gives no child, where the process does not fork', function (): void {
    $asked = 0;
    $fork = static function () use (&$asked): int {
        $asked++;

        return 4_321;
    };

    expect(Forked::child(forks: false, fork: $fork))->toBeInstanceOf(NotGiven::class)
        ->and($asked)->toBe(0);
});

it('forks a child beside the gate, which ends as its parent waits for it', function (): void {
    $child = Forked::besideTheGate();

    if ($child === 0) {
        pcntl_exec('/usr/bin/true');
    }

    $status = 0;
    $ended = is_int($child) ? pcntl_waitpid($child, $status) : -1;

    expect($child)->toBeInt()
        ->and($ended)->toBe($child)
        ->and(is_int($status) && pcntl_wifexited($status))->toBeTrue();
})->skip(fn(): bool => ! Forking::besideTheGate(), 'The process cannot fork beside the gate.');
