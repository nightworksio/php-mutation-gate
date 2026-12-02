<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\PestVersion;
use NightWorksIO\MutationGate\Adapter\Pest\Project;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Tests\Support\Scratch;

afterEach(function (): void {
    Scratch::sweep();
});

it('reads the version the installed Pest names itself by, and names none where it is not installed or names none', function (): void {
    $installed = Scratch::directory();
    Scratch::write($installed, 'vendor/pestphp/pest/src/Pest.php', "<?php\nnamespace Pest;\nfunction version(): string\n{\n    return '4.1.2';\n}\n");
    $unnamed = Scratch::directory();
    Scratch::write($unnamed, 'vendor/pestphp/pest/src/Pest.php', "<?php\nnamespace Pest;\n");
    $project = static fn(string $root): Project => Project::at($root, Paths::of(Path::of('tests')), Path::of('.mutation-gate'), Path::of('vendor'));

    expect(PestVersion::of($project($installed)))->toBe('4.1.2')
        ->and(PestVersion::of($project($unnamed)))->toBeInstanceOf(NotGiven::class)
        ->and(PestVersion::of($project(Scratch::directory())))->toBeInstanceOf(NotGiven::class);
});
