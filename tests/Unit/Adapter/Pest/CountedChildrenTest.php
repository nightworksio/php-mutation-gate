<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\ChildRecording;
use NightWorksIO\MutationGate\Adapter\Pest\Command;
use NightWorksIO\MutationGate\Adapter\Pest\CountedChildren;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Config\ChildCoverage;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Runner\MemoryCap;
use NightWorksIO\MutationGate\Core\Runner\PcovReach;
use NightWorksIO\MutationGate\Tests\Support\Scratch;

afterEach(function (): void {
    Scratch::sweep();
});

/** The counted children written beside a map in a scratch project, the project's PHP prepending this file. */
function countedChildrenWritten(string $root, string $prepended): CountedChildren
{
    $children = CountedChildren::beside(
        sprintf('%s/map', $root),
        ChildCoverage::Counted,
        PcovReach::under($root, Path::of('vendor')),
        $prepended,
        NotGiven::value(),
    );

    return $children instanceof CountedChildren ? $children : throw new LogicException('unwritten');
}

it('writes a script that runs what PHP prepends first, then loads the recording by path and starts it', function (): void {
    $root = Scratch::directory();
    $directory = sprintf('%s/map/child-lines', $root);
    $recording = sprintf(
        "require_once %s;\n\\%s::recording(%s);\n",
        var_export((string) new ReflectionClass(ChildRecording::class)->getFileName(), return: true),
        ChildRecording::class,
        var_export(sprintf('%s/by-test', $directory), return: true),
    );

    countedChildrenWritten($root, '');
    $alone = file_get_contents(sprintf('%s/child-lines.php', $directory));
    countedChildrenWritten($root, '/p/first.php');

    expect($alone)->toBe(sprintf("<?php\n\ndeclare(strict_types=1);\n\n%s", $recording))
        ->and(file_get_contents(sprintf('%s/child-lines.php', $directory)))
        ->toBe(sprintf("<?php\n\ndeclare(strict_types=1);\n\nrequire '/p/first.php';\n%s", $recording))
        ->and(file_get_contents(sprintf('%s/child-lines.ini', $directory)))
        ->toContain('pcov.enabled=1')
        ->toContain(sprintf('auto_prepend_file="%s/child-lines.php"', $directory))
        ->and(is_dir(sprintf('%s/by-test', $directory)))->toBeTrue();
});

it('scans the ini file after the directories the command scans, or else those this process scans', function (): void {
    $root = Scratch::directory();
    $children = countedChildrenWritten($root, '');
    $directory = sprintf('%s/map/child-lines', $root);
    $scanned = getenv(MemoryCap::SCAN_DIR);
    putenv(sprintf('%s=/ambient', MemoryCap::SCAN_DIR));
    $told = $children->onto(Command::of('pest')->with([MemoryCap::SCAN_DIR => '/told']))->environment();
    $ambient = $children->onto(Command::of('pest'))->environment();
    putenv(is_string($scanned) ? sprintf('%s=%s', MemoryCap::SCAN_DIR, $scanned) : MemoryCap::SCAN_DIR);

    expect($told[MemoryCap::SCAN_DIR])->toBe(sprintf('/told%s%s', PATH_SEPARATOR, $directory))
        ->and($ambient[MemoryCap::SCAN_DIR])->toBe(sprintf('/ambient%s%s', PATH_SEPARATOR, $directory));
});

it('takes the whole files of lines a run\'s processes wrote, skipping what is not whole, and leaves nothing behind', function (): void {
    $root = Scratch::directory();
    countedChildrenWritten($root, '');
    $lines = CountedChildren::linesBeside(sprintf('%s/map', $root));
    file_put_contents(sprintf('%s/1-1.json', $lines), '{"test": "T::a", "lines": {"/p/F.php": [3], "/p/G.php": [1]}}');
    file_put_contents(sprintf('%s/2-2.json', $lines), '{"test": "T::b", "lines": {"/p/F.php": [5]}}');
    file_put_contents(sprintf('%s/3-3.json', $lines), '{"test": 7, "lines": {"/p/F.php": [6]}}');
    file_put_contents(sprintf('%s/4-4.json', $lines), '{"test": "T::c", "lines": {"/p/F.php": [6], "/p/G.php": "1"}}');
    file_put_contents(sprintf('%s/5-5.json', $lines), 'not json');
    file_put_contents(sprintf('%s/7-7.json', $lines), '{"test": "T::b", "lines": {"/p/F.php": [6, "4"]}}');
    file_put_contents(sprintf('%s/6-6.json.part', $lines), '{"test": "T::a", "lines": {"/p/F.php": [6]}}');

    $taken = CountedChildren::takenBeside(sprintf('%s/map', $root));

    expect($taken->onto(['T::a', 'T::b', 'T::c'], ['/p/F.php' => [3 => [], 4 => [], 5 => [], 6 => []], '/p/G.php' => [1 => []]]))
        ->toBe(['/p/F.php' => [3 => [0], 4 => [], 5 => [1], 6 => []], '/p/G.php' => [1 => [0]]])
        ->and(is_dir(sprintf('%s/map/child-lines', $root)))->toBeFalse()
        ->and(CountedChildren::takenBeside(sprintf('%s/map', $root))->onto(['T::a'], ['/p/F.php' => [3 => []]]))
        ->toBe(['/p/F.php' => [3 => []]]);
});

it('refuses a map or a project whose path PHP reads as ini syntax, naming the first path it cannot read', function (): void {
    $root = Scratch::directory();
    $quoted = sprintf('%s/a"b', $root);
    mkdir($quoted);
    $beside = static fn(string $at, string $project): CountedChildren|CannotJudge => CountedChildren::beside(
        sprintf('%s/map', $at),
        ChildCoverage::Counted,
        PcovReach::under($project, Path::of('vendor')),
        '',
        NotGiven::value(),
    );
    $unread = 'PHP cannot read %s in an ini file: it reads a ", a ${ or a \\ in a value as ini syntax.';

    expect([$beside($quoted, $root), $beside($root, $quoted)])->toEqual([
        CannotJudge::because(sprintf($unread, sprintf('%s/map/child-lines/child-lines.php', $quoted))),
        CannotJudge::because(sprintf($unread, $quoted)),
    ]);
});
