<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\ChildRecording;
use NightWorksIO\MutationGate\Adapter\Pest\CoverageRunning;
use NightWorksIO\MutationGate\Adapter\Pest\GateVariable;
use NightWorksIO\MutationGate\Adapter\Pest\Project;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Config\ChildCoverage;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Runner\CoverageRun;
use NightWorksIO\MutationGate\Core\Runner\MemoryCap;
use NightWorksIO\MutationGate\Core\Runner\Ran;
use NightWorksIO\MutationGate\Core\Test\WholeSuite;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\ShellFake;

afterEach(function (): void {
    Scratch::sweep();
});

/**
 * The variables of the command a coverage run counting this way starts, of those that count a test's processes' lines.
 *
 * @return array<string, string|false>
 */
function coverageRunningCounted(ChildCoverage $counting): array
{
    $root = Scratch::directory();
    $shell = ShellFake::answering(Ran::finished(succeeded: true, output: ''));
    $directory = sprintf('%s/.mutation-gate/coverage', $root);
    new CoverageRunning(Project::at($root, Paths::none(), Path::of('.mutation-gate'), Path::of('vendor')), $shell, $counting)
        ->into(CoverageRun::of(WholeSuite::tests(), Path::of('.mutation-gate/coverage')), $directory);
    $told = $shell->commands()[0]->environment();

    return array_intersect_key($told, [GateVariable::ChildLines->value => true, MemoryCap::SCAN_DIR => true]);
}

it('has a counted run\'s tests name themselves to their processes, which scan the ini file beside its map, and an uncounted run neither', function (): void {
    $counted = coverageRunningCounted(ChildCoverage::Counted);
    $uncounted = coverageRunningCounted(ChildCoverage::Off);
    $lines = (string) ($counted[GateVariable::ChildLines->value] ?? '');

    expect(str_ends_with($lines, '/.mutation-gate/coverage/child-lines/by-test'))->toBeTrue()
        ->and(is_dir($lines))->toBeTrue()
        ->and(str_ends_with((string) ($counted[MemoryCap::SCAN_DIR] ?? ''), '/.mutation-gate/coverage/child-lines'))->toBeTrue()
        ->and($uncounted[GateVariable::ChildLines->value] ?? null)->toBeFalse()
        ->and((string) ($uncounted[MemoryCap::SCAN_DIR] ?? ''))->not->toContain('/child-lines')
        ->and(ChildRecording::TEST)->toBe('LINES_RUN_FOR_TEST');
});

it('starts no coverage run for a project whose path PHP cannot read in the ini file that counts its tests\' processes', function (): void {
    $root = sprintf('%s/a"b', Scratch::directory());
    mkdir($root);
    $shell = ShellFake::answering(Ran::finished(succeeded: true, output: ''));
    $directory = sprintf('%s/.mutation-gate/coverage', $root);
    $ran = new CoverageRunning(Project::at($root, Paths::none(), Path::of('.mutation-gate'), Path::of('vendor')), $shell, ChildCoverage::Counted)
        ->into(CoverageRun::of(WholeSuite::tests(), Path::of('.mutation-gate/coverage')), $directory);

    expect($ran)->toBeInstanceOf(CannotJudge::class)
        ->and($shell->commands())->toBe([]);
});
