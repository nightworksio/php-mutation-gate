<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Runner\Forking;

it('forks only where this PHP holds both pcntl and posix', function (): void {
    expect(Forking::isAvailable())->toBe(extension_loaded('pcntl') && extension_loaded('posix'));
});

it('forks where both the fork and the signal are there, and with either alone it does not', function (array $there, bool $forks): void {
    expect(Forking::where(static fn(string $function): bool => in_array($function, $there, strict: true)))->toBe($forks);
})->with([
    'both' => [['pcntl_fork', 'posix_kill'], true],
    'the fork alone' => [['pcntl_fork'], false],
    'the signal alone' => [['posix_kill'], false],
    'neither' => [[], false],
]);

it('forks a child beside the gate wherever it can fork, the gate not running from its PHAR', function (): void {
    expect(Phar::running(returnPhar: false))->toBe('')
        ->and(Forking::besideTheGate())->toBe(Forking::isAvailable());
});
