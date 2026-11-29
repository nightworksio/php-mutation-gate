<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\CoveringFiles;
use NightWorksIO\MutationGate\Adapter\Pest\Split\FirstPass;
use NightWorksIO\MutationGate\Adapter\Pest\Split\Streaming;
use NightWorksIO\MutationGate\Adapter\Process\LiveProcesses;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\Tree;

afterEach(function (): void {
    Scratch::sweep();
});

/**
 * What a first pass of these sites left in the streams' directory, by name, the killers' ids as written, and the
 * sites it left for a second pass: each mutant's likely killer is this test, where it has one.
 *
 * @param  array<string, bool>                       $hinted whether each mutant has a likely killer
 * @return array{list<string>, string, list<string>}
 */
function firstPassOver(string $test, array $hinted, bool $streamsKillers): array
{
    $directory = Scratch::directory();
    CoveringFiles::forget(Tree::at('tests/Unit/Adapter/Pest/Split'));
    $sites = array_map(static fn(bool $has): array => ['f1', 1, $has ? $test : '', []], $hinted);
    $held = array_map(static fn(): array => [$test], $hinted);
    [, $unrun] = new FirstPass($sites, $held)
        ->of(new Streaming($directory, [], ['-r', 'exit(0);', '--'], 1, 1, new LiveProcesses()), killers: $streamsKillers);
    $ids = sprintf('%s/killers-1.ids', $directory);
    $left = glob(sprintf('%s/*', $directory));

    return [
        array_map(basename(...), $left === false ? [] : $left),
        is_file($ids) ? (string) file_get_contents($ids) : '',
        array_keys($unrun),
    ];
}

it('runs only the likely killers where it streams killers and a site has one, leaving each site without one to the second pass', function (): void {
    $test = sprintf('%s::it_streams', $this::class);

    expect(firstPassOver($test, ['m1' => true, 'm2' => false], streamsKillers: true))
        ->toBe([['killers-1.ids', 'plan-1-0.json'], sprintf("%s\n", $test), ['m2']]);
});

it('streams every site\'s covering tests in its first pass, leaving none, where it streams no killers or no site has one', function (
    bool $hinted,
    bool $streamsKillers,
): void {
    $test = sprintf('%s::it_streams', $this::class);

    expect(firstPassOver($test, ['m1' => $hinted, 'm2' => false], $streamsKillers))->toBe([['plan-1-0.json'], '', []]);
})->with([
    'killers not streamed' => [true, false],
    'no site has a killer' => [false, true],
]);
