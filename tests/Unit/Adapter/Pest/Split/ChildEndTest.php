<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\Split\ChildEnd;

it('kills its mutant where the child failed or ended, not where it passed, overran or was lost', function (): void {
    expect(array_map(static fn(ChildEnd $end): bool => $end->kills(), ChildEnd::cases()))
        ->toBe([false, true, true, false, false]);
});

it('decides its mutant where the child failed, ended or overran, not where it passed or was lost', function (): void {
    expect(array_map(static fn(ChildEnd $end): bool => $end->decides(), ChildEnd::cases()))
        ->toBe([false, true, true, true, false]);
});
