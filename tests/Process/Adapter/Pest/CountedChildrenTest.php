<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\ChildRecording;
use NightWorksIO\MutationGate\Adapter\Pest\Command;
use NightWorksIO\MutationGate\Adapter\Pest\CountedChildren;
use NightWorksIO\MutationGate\Adapter\Pest\GateVariable;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Config\ChildCoverage;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Runner\MemoryCap;
use NightWorksIO\MutationGate\Core\Runner\PcovReach;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use Symfony\Component\Process\Process;

$holds = ['holds:src/Adapter/Pest/CountedChildren.php', 'holds:src/Adapter/Pest/ChildRecording.php'];

afterEach(function (): void {
    Scratch::sweep();
});

/** The script and ini a coverage run counting this way writes beside a map in this project's root. */
function countedChildrenBeside(string $root, ChildCoverage $counting): CountedChildren|CannotJudge
{
    return CountedChildren::beside(
        sprintf('%s/map', $root),
        $counting,
        PcovReach::under($root, Path::of('vendor')),
        (string) ini_get('auto_prepend_file'),
        NotGiven::value(),
    );
}

/**
 * Whether a PHP script ran through under a command's variables, its process named to this test or to none.
 *
 * @param list<string> $arguments
 */
function countedChildrenRan(Command $command, string $script, string|false $test, array $arguments = []): bool
{
    $process = new Process([PHP_BINARY, $script, ...$arguments], null, [...getenv(), ...$command->environment(), ChildRecording::TEST => $test]);

    return $process->run() === 0;
}

it('counts nothing under off, and leaves no earlier run\'s lines beside the map', function (): void {
    $root = Scratch::directory();
    Scratch::write($root, 'map/child-lines/by-test/1-1.json', '{"test": "T::stale", "lines": {}}');
    $children = countedChildrenBeside($root, ChildCoverage::Off);

    expect($children instanceof CountedChildren ? $children->onto(Command::of('pest')) : $children)->toEqual(Command::of('pest'))
        ->and(is_dir(sprintf('%s/map/child-lines', $root)))->toBeFalse();
})->group(...$holds);

it('has each PHP process a named test starts record the lines it ran as that test\'s, and none that measures itself or runs between tests', function (): void {
    $root = (string) realpath(Scratch::directory());
    Scratch::write($root, 'src/Value.php', "<?php\n\nreturn 'value';\n");
    $script = sprintf('%s/src/Value.php', $root);
    $children = countedChildrenBeside($root, ChildCoverage::Counted);
    $command = $children instanceof CountedChildren ? $children->onto(Command::of('pest')) : Command::of('pest');
    $lines = CountedChildren::linesBeside(sprintf('%s/map', $root));

    $ran = [
        countedChildrenRan($command, $script, 'T::named'),
        countedChildrenRan($command, $script, test: false),
        countedChildrenRan($command, $script, ''),
        countedChildrenRan($command, $script, 'T::measuring', ['--coverage-php=elsewhere.php']),
    ];
    Scratch::write($root, 'map/child-lines/by-test/9-9.json.part', sprintf('{"test": "T::measuring", "lines": {"%s": [4]}}', $script));

    expect($ran)->toBe([true, true, true, true])
        ->and($command->environment())->toMatchArray([GateVariable::ChildLines->value => $lines])
        ->and(str_ends_with((string) $command->environment()[MemoryCap::SCAN_DIR], sprintf('%s/map/child-lines', $root)))->toBeTrue()
        ->and(CountedChildren::takenBeside(sprintf('%s/map', $root))->onto(['', 'T::named', 'T::measuring'], [$script => [3 => [], 4 => []]]))
        ->toBe([$script => [3 => [1], 4 => []]])
        ->and(is_dir(sprintf('%s/map/child-lines', $root)))->toBeFalse();
})->group(...$holds)->skip(fn(): bool => ! extension_loaded('pcov'), 'pcov records the lines');

it('has a process two recordings start in, as where a gate measures a test that measures its own, write its lines to each', function (): void {
    $root = (string) realpath(Scratch::directory());
    Scratch::write($root, 'src/Value.php', "<?php\n\nreturn 'value';\n");
    $script = sprintf('%s/src/Value.php', $root);
    $reach = PcovReach::under($root, Path::of('vendor'));
    $outer = CountedChildren::beside(sprintf('%s/outer', $root), ChildCoverage::Counted, $reach, '', NotGiven::value());
    $inner = CountedChildren::beside(sprintf('%s/inner', $root), ChildCoverage::Counted, $reach, sprintf('%s/outer/child-lines/child-lines.php', $root), NotGiven::value());
    $command = $inner instanceof CountedChildren ? $inner->onto(Command::of('pest')) : Command::of('pest');

    expect($outer)->toBeInstanceOf(CountedChildren::class)
        ->and(countedChildrenRan($command, $script, 'T::named'))->toBeTrue()
        ->and(CountedChildren::takenBeside(sprintf('%s/outer', $root))->onto(['T::named'], [$script => [3 => []]]))->toBe([$script => [3 => [0]]])
        ->and(CountedChildren::takenBeside(sprintf('%s/inner', $root))->onto(['T::named'], [$script => [3 => []]]))->toBe([$script => [3 => [0]]]);
})->group(...$holds)->skip(fn(): bool => ! extension_loaded('pcov'), 'pcov records the lines');

it('refuses a project whose path PHP reads as ini syntax', function (): void {
    $root = sprintf('%s/a"b', Scratch::directory());
    mkdir($root, recursive: true);

    expect(countedChildrenBeside($root, ChildCoverage::Counted))->toBeInstanceOf(CannotJudge::class);
})->group(...$holds);
