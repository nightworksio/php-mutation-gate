<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Native\MutantDirectory;

it('names a mutant\'s directory by its id, and a part of it by a directory under that', function (): void {
    expect(MutantDirectory::of('ab12', ''))->toBe('ab12')
        ->and(MutantDirectory::of('ab12', 'part-3'))->toBe('ab12/part-3');
});
