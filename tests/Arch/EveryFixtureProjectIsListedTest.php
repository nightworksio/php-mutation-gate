<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Tests\Support\OwnFixtures;
use NightWorksIO\MutationGate\Tests\Support\Tree;

/** What marks a directory of a contract suite as a fixture project the suite reads. */
const FIXTURE_PROJECT_MARKS = ['src', 'tests', 'composer.json', 'phpunit.xml'];

/** @return list<string> the globs `reach.fixtures` lists in this config */
function fixtureGlobsIn(string $config): array
{
    $decoded = json_decode($config, associative: true);
    $reach = is_array($decoded) && is_array($decoded['reach'] ?? null) ? $decoded['reach'] : [];
    $globs = is_array($reach['fixtures'] ?? null) ? $reach['fixtures'] : [];

    return array_values(array_filter($globs, is_string(...)));
}

/**
 * Each directory of a contract suite holding a fixture project's marks that no glob matches.
 *
 * @param  list<string> $directories
 * @param  list<string> $globs
 * @return list<string>
 */
function fixtureProjectsUnlisted(array $directories, array $globs): array
{
    $unlisted = [];

    foreach ($directories as $directory) {
        $matched = array_filter($globs, static fn(string $glob): bool => fnmatch($glob, $directory, FNM_PATHNAME));
        $unlisted = $matched === [] ? [...$unlisted, $directory] : $unlisted;
    }

    return $unlisted;
}

/** @return list<string> each directory of a contract suite, from the root, that holds a fixture project's marks */
function fixtureProjectsOnDisk(): array
{
    $root = Tree::root();
    $projects = [];

    $found = glob(sprintf('%s/tests/Contract/*/*', $root), GLOB_ONLYDIR);

    foreach (is_array($found) ? $found : [] as $directory) {
        $path = substr($directory, strlen($root) + 1);
        $marked = array_filter(FIXTURE_PROJECT_MARKS, static fn(string $mark): bool => file_exists(sprintf('%s/%s', $directory, $mark)));
        $projects = $marked === [] || OwnFixtures::holds($path) ? $projects : [...$projects, $path];
    }

    return $projects;
}

it('lists every fixture project the contract suites read in reach.fixtures, so a change to one reaches only its tests', function (): void {
    $globs = fixtureGlobsIn((string) file_get_contents(Tree::at('mutation-gate.json')));

    expect(fixtureProjectsOnDisk())->not->toBe([])
        ->and(fixtureProjectsUnlisted(fixtureProjectsOnDisk(), $globs))->toBe([], 'mutation-gate.json leaves these out of reach.fixtures');
});

it('names each fixture project no glob of reach.fixtures matches', function (): void {
    expect(fixtureProjectsUnlisted(['tests/Contract/A/one', 'tests/Contract/A/two', 'tests/Fixtures/three'], ['tests/Contract/A/one', 'tests/Fixtures/*']))
        ->toBe(['tests/Contract/A/two'])
        ->and(fixtureGlobsIn('{"reach":{"fixtures":["a",1,"b/*"]}}'))->toBe(['a', 'b/*'])
        ->and(fixtureGlobsIn('[]'))->toBe([]);
});
