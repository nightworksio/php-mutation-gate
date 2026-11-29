<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Cli\Flow\Once;

it('makes what a key is asked for once, and what another key is asked for apart', function (): void {
    /** @var Once<stdClass> $once */
    $once = new Once();
    $made = 0;
    $making = static function () use (&$made): stdClass {
        ++$made;

        return new stdClass();
    };
    $first = $once->of('a', $making);

    expect($once->of('a', $making))->toBe($first)
        ->and($once->of('b', $making))->not->toBe($first)
        ->and($once->of('a', $making))->toBe($first)
        ->and($made)->toBe(2);
});
