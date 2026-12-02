<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest;

use function array_flip;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_push;
use function array_unique;
use function array_values;
use function basename;
use function dirname;
use function explode;
use function file_get_contents;
use function hash;
use function implode;
use function is_array;
use function is_dir;
use function is_file;
use function is_link;
use function mb_strtoupper;

use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\File\Contents;
use NightWorksIO\MutationGate\Core\File\Missing;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Php\Names;
use NightWorksIO\MutationGate\Core\Php\TopLevel;
use NightWorksIO\MutationGate\Core\Test\TestClassFiles;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Test\TestMethod;
use NightWorksIO\MutationGate\Core\Test\TestsByClass;

use function preg_replace;
use function preg_replace_callback;
use function scandir;
use function sort;
use function sprintf;
use function str_replace;

/**
 * The test files of a project, which of them hold a class a filter's
 * `<Class>::` selects, and which hold a test. Pest names a test file's class
 * after its path, keeping only its letters and digits, and PHPUnit names it
 * after its file, so a file is selected when that name ends in the class the
 * filter names; a file holds a test where Pest declares its class for the
 * file, or the file declares it itself.
 *
 * It lists the files, and names each one's class, once, and answers each set
 * of classes once, by searching the class names from their ends rather than
 * reading them all: many units share a set, and a project holds thousands of
 * test files.
 *
 * @internal
 */
final class TestFiles
{
    /** What Pest removes from a file's name to make its class name. */
    private const array NOT_IN_A_CLASS_NAME = ['/%[a-fA-F0-9]{2}/', '/[^\p{L}\p{N}]/u'];

    /** The first letter of a path where `ucfirst` raises it: an ASCII lower-case one. */
    private const string LOWER_FIRST = '/^[a-z]/';

    /**
     * What Pest removes from a file's path to make its class's full name: a
     * percent-encoded byte, then all but letters, digits and namespace
     * separators. Pest also removes a `\` before a quote, but only one its
     * own escaping added, so a path as written keeps the separator before it.
     */
    private const array NOT_IN_A_CLASS_PATH = ['/%[a-fA-F0-9]{2}/', '/[^\p{L}\p{N}\\\\]/u'];

    /** @var list<array<string, string>> each test file's class name, by its path, once listed */
    private array $listed = [];

    /** @var list<ClassNameEndings> each test file's class name, read from its end, once listed */
    private array $endings = [];

    /** @var list<Paths> every test file, listed with the class names */
    private array $every = [];

    /** @var array<string, Paths> the files each set of classes names, by the set */
    private array $named = [];

    /** @var array<string, Paths> the files that hold a test of each set of classes, by the set */
    private array $held = [];

    /** @var list<array{CoverageMap, TestsByClass}> the tests of the map last asked about, by class, once read */
    private array $byClass = [];

    /** @var array<string, Names> the names each test file's code declares, by the digest of the code */
    private array $declared = [];

    /** @var list<TestFilePlaces> where each test file stands by its class and its name, once listed */
    private array $places = [];

    /** @var array<string, Names|Missing> the names each test file declares, by its path, where files stand still */
    private array $standing = [];

    /**
     * @param bool $still whether the test files stand still while it is asked
     *                    about, as they do through one scan, so each is read once
     */
    public function __construct(private readonly Project $project, private readonly bool $still = false)
    {
    }

    /** Every PHP file under the project's test directories, each directory's entries in name order. */
    public function all(): Paths
    {
        $this->classes();

        return $this->every[0];
    }

    /**
     * The files whose class name ends in one of these class names.
     *
     * @param list<string> $classes
     */
    public function naming(array $classes): Paths
    {
        $asked = array_unique($classes);
        sort($asked);
        $key = implode("\n", $asked);

        if (! array_key_exists($key, $this->named)) {
            $files = array_keys($this->classes());
            $this->named[$key] = Paths::of(...array_map(
                static fn(int $place): Path => Path::of($files[$place]),
                $this->endings()->placesEndingIn($asked),
            ));
        }

        return $this->named[$key];
    }

    /**
     * Those of a map's tests that these test files hold: the tests of the
     * class Pest declares for each file, named after its path, and of each
     * class a file declares itself, or is named after where the file is gone.
     */
    public function holding(Paths $files, CoverageMap $map): TestIds
    {
        $tests = $this->testsOf($map);
        $placed = TestClassFiles::held($tests, $files, $this->declaredIn(...));
        $pest = [];

        foreach ($files as $file) {
            $pest[] = $this->pestClassOf($file);
        }

        return $placed->and($tests->in($pest));
    }

    /**
     * The test files that hold one of these tests: the file Pest declares a
     * test's class for, or the file named after the class that declares it
     * itself. A file under the test directories that holds none of them, such
     * as a helper whose name ends in a test's class name, is not one.
     */
    public function holdingAny(TestIds $tests): Paths
    {
        $classes = array_unique(array_map(TestMethod::classOf(...), [...$tests]));
        sort($classes);
        $key = implode("\n", $classes);

        if (! array_key_exists($key, $this->held)) {
            $this->held[$key] = $this->holdingAClassOf($classes);
        }

        return $this->held[$key];
    }

    /**
     * The test files that hold a test of one of these classes: those Pest
     * declares one for, in the order they are listed, then those that declare
     * one themselves.
     *
     * @param list<string> $classes fully qualified
     */
    private function holdingAClassOf(array $classes): Paths
    {
        $wanted = array_flip($classes);
        $declaring = TestClassFiles::wanting($classes);
        $pest = [];

        foreach ($this->mayHold([...$classes, ...$declaring->shortNames()]) as $file) {
            $code = $declaring->mayDeclare($file) ? $this->declaredIn($file) : Missing::at($file);
            $declaring = $code instanceof Names ? $declaring->readIn($file, $code) : $declaring;
            $pest = array_key_exists($this->pestClassOf($file), $wanted) ? [...$pest, $file] : $pest;
        }

        return Paths::of(...$pest, ...$declaring->files());
    }

    /**
     * The test files Pest declares one of these classes for, or that are
     * named after one of these names, in the order they are listed: the only
     * files that may hold a test of the classes, each found by an index built
     * once for every set asked about.
     *
     * @param  list<string> $names
     * @return list<Path>
     */
    private function mayHold(array $names): array
    {
        $this->places[0] ??= TestFilePlaces::of($this->all(), $this->pestClassOf(...));

        return $this->places[0]->standingFor($names);
    }

    /** The map's tests by class, read once while it is the map asked about. */
    private function testsOf(CoverageMap $map): TestsByClass
    {
        if ($this->byClass === [] || $this->byClass[0][0] !== $map) {
            $this->byClass = [[$map, TestsByClass::of($map->tests())]];
        }

        return $this->byClass[0][1];
    }

    /** What a test file holds, or that it is gone. */
    /**
     * The names a test file's code declares, each code read once, and each
     * file once where the files stand still; or that the file is gone.
     */
    private function declaredIn(Path $file): Names|Missing
    {
        return $this->still
            ? $this->standing[$file->value()] ??= $this->declaredNow($file)
            : $this->declaredNow($file);
    }

    /** The names a test file's code declares as it is now, each code read once; or that the file is gone. */
    private function declaredNow(Path $file): Names|Missing
    {
        $code = $this->contentsOf($file);

        if (! $code instanceof Contents) {
            return $code;
        }

        $key = hash('xxh3', $code->text());

        if (! array_key_exists($key, $this->declared)) {
            $this->declared[$key] = TopLevel::read($code)->declares();
        }

        return $this->declared[$key];
    }

    private function contentsOf(Path $file): Contents|Missing
    {
        $disk = $this->project->absolute($file);

        return is_file($disk) ? Contents::of(sprintf('%s', file_get_contents($disk))) : Missing::at($file);
    }

    /**
     * The class Pest declares for a test file, from its path from the
     * project's root, as Pest's test case factory spells it: the directory
     * with its first letter raised and the name up to its first dot, with
     * only letters, digits and namespace separators kept, under `P`.
     */
    private function pestClassOf(Path $file): string
    {
        $name = explode('.', basename($file->value()))[0];
        $directory = dirname($this->raised($file->value()));
        $spelt = str_replace('/', '\\', sprintf('%s/%s', $directory, $name));

        return sprintf('P\\%s', preg_replace(self::NOT_IN_A_CLASS_PATH, '', $spelt) ?? $spelt);
    }

    /** A path with its first letter raised where it is an ASCII one, as PHP's `ucfirst` raises it. */
    private function raised(string $path): string
    {
        return preg_replace_callback(
            self::LOWER_FIRST,
            static fn(array $first): string => mb_strtoupper($first[0]),
            $path,
        ) ?? $path;
    }

    /** @return array<string, string> each test file's class name, by its path as the project spells it */
    private function classes(): array
    {
        if ($this->listed === []) {
            $classes = [];

            foreach ($this->project->tests() as $directory) {
                foreach (self::under($this->project->absolute($directory)) as $found) {
                    $path = $this->project->relative($found);
                    $name = $path->stem();
                    $classes[$path->value()] = preg_replace(self::NOT_IN_A_CLASS_NAME, '', $name) ?? $name;
                }
            }

            $this->listed = [$classes];
            $this->every = [Paths::of(...array_map(Path::of(...), array_keys($classes)))];
        }

        return $this->listed[0];
    }

    /** Each test file's class name, read from its end, by the file's place among them all. */
    private function endings(): ClassNameEndings
    {
        if ($this->endings === []) {
            $this->endings = [ClassNameEndings::of(array_values($this->classes()))];
        }

        return $this->endings[0];
    }

    /** @return list<string> the PHP files an entry of a directory is, or holds, by their paths on disk */
    private static function entry(string $directory, string $entry): array
    {
        $path = sprintf('%s/%s', $directory, $entry);

        return match (true) {
            $entry === '.' || $entry === '..' || (is_link($path) && is_dir($path)) => [],
            is_dir($path) => self::under($path),
            Path::of($entry)->isPhp() => [$path],
            default => [],
        };
    }

    /** @return list<string> every PHP file under a directory, by its path on disk */
    private static function under(string $directory): array
    {
        $entries = is_dir($directory) ? scandir($directory) : [];
        $found = [];

        foreach (is_array($entries) ? $entries : [] as $entry) {
            array_push($found, ...self::entry($directory, $entry));
        }

        return $found;
    }
}
