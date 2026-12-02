<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Config\StreamChildren;

it('reads how many children a stream forks as the gate told a process: a count of at least one, the cores, or one', function (string|false $told, int|StreamChildren $children): void {
    expect(StreamChildren::told($told))->toBe($children);
})->with([
    'a count' => ['4', 4],
    'one' => ['1', 1],
    'none, which is one' => ['0', 1],
    'fewer than none, which is one' => ['-3', 1],
    'the cores' => ['cores', StreamChildren::Cores],
    'nothing told' => [false, 1],
    'a word it does not know' => ['many', 1],
]);
