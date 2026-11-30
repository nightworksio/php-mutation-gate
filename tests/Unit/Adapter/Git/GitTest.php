<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Git\CommitObject;
use NightWorksIO\MutationGate\Adapter\Git\Git;
use NightWorksIO\MutationGate\Adapter\Git\GitVersion;
use NightWorksIO\MutationGate\Core\Change\CannotTell;
use NightWorksIO\MutationGate\Core\Change\JudgedCommit;
use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\File\ByPath;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Proof\Scope;
use NightWorksIO\MutationGate\Tests\Support\Repository;
use NightWorksIO\MutationGate\Tests\Support\Scratch;

afterEach(function (): void {
    Scratch::sweep();
});

it('reads the version git prints, and one it cannot read as older than every version', function (string $printed, bool $mergesTrees): void {
    expect(GitVersion::printed($printed)->isAtLeast(GitVersion::printed('git version 2.38')))->toBe($mergesTrees);
})->with([
    'a release' => ['git version 2.38.0', true],
    'a vendor\'s build' => ['git version 2.50.1 (Apple Git-155)', true],
    'a later major' => ['git version 3.0.0', true],
    'one minor short' => ['git version 2.37.9', false],
    'an earlier major' => ['git version 1.99.0', false],
    'not a version' => ['hub version 2.40.0', false],
]);

it('reads a version it cannot read as the first of all, 0.0', function (): void {
    $unread = GitVersion::printed('hub version 2.40.0');

    expect([$unread->isAtLeast(GitVersion::printed('git version 0.0')), $unread->isAtLeast(GitVersion::printed('git version 0.1'))])
        ->toBe([true, false]);
});

it('reads a commit\'s tree and parents from its headers alone, never from its message', function (): void {
    $printed = sprintf(
        "tree %s\nparent %s\nparent %s\nauthor Gate <gate@example.com> 1 +0000\n\nMerge\n\nparent %s\ntree %s\n",
        str_repeat('e', 40),
        str_repeat('a', 40),
        str_repeat('b', 40),
        str_repeat('c', 40),
        str_repeat('f', 40),
    );
    $read = CommitObject::read(str_repeat('d', 40), $printed);

    expect($read instanceof JudgedCommit ? [
        $read->tree()->id(),
        array_map(static fn(Revision $parent): string => $parent->name(), [...$read->parents()]),
    ] : $read)->toBe([str_repeat('e', 40), [str_repeat('a', 40), str_repeat('b', 40)]])
        ->and(CommitObject::read(str_repeat('d', 40), "author Gate\n\ntree x\n"))->toBeInstanceOf(CannotTell::class);
});

it('needs no repository to say when no file last changed', function (): void {
    expect(Git::at(Scratch::directory())->lastChanged(Paths::none()))->toEqual(ByPath::none());
});

it('names the default branch as the origin\'s head names it, and cannot tell where the origin names none', function (): void {
    $repository = Repository::empty()->write('README.md', 'x')->commit('first');
    $untold = Git::at($repository->root)->defaultBranch();
    $repository->git('update-ref', 'refs/remotes/origin/release/2.x', 'HEAD');
    $repository->git('symbolic-ref', 'refs/remotes/origin/HEAD', 'refs/remotes/origin/release/2.x');

    expect($untold)->toBeInstanceOf(CannotTell::class)
        ->and(Git::at($repository->root)->defaultBranch())->toEqual(Scope::branchNamed('release/2.x'));
});
