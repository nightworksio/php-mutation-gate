<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Mutant\NativeIds;

it('holds each native id once, in the order they were added', function (): void {
    $ids = NativeIds::of('b', 'a', 'b');

    expect([...$ids])->toBe(['b', 'a'])
        ->and($ids)->toHaveCount(2)
        ->and([...NativeIds::none()])->toBe([])
        ->and(NativeIds::none())->toHaveCount(0);
});

it('joins these ids and those not among them, these first, without changing either', function (): void {
    $these = NativeIds::of('a', 'b');
    $those = NativeIds::of('b', 'c');

    expect([...$these->and($those)])->toBe(['a', 'b', 'c'])
        ->and([...$these])->toBe(['a', 'b'])
        ->and([...$those])->toBe(['b', 'c'])
        ->and([...NativeIds::none()->and($those)])->toBe(['b', 'c']);
});
