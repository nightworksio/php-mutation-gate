<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Unexecutable;

use function array_key_exists;
use function array_merge;
use function count;
use function file_get_contents;
use function implode;
use function is_file;
use function is_string;

use NightWorksIO\MutationGate\Adapter\Pest\Covering;
use NightWorksIO\MutationGate\Adapter\Pest\Project;
use NightWorksIO\MutationGate\Adapter\Pest\TestFiles;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\File\Contents;
use NightWorksIO\MutationGate\Core\File\DiskPath;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Php\Codebase;
use NightWorksIO\MutationGate\Core\Php\Executable;
use NightWorksIO\MutationGate\Core\Php\MatchArms;
use NightWorksIO\MutationGate\Core\Php\Source;
use NightWorksIO\MutationGate\Core\Php\StatementTail;
use NightWorksIO\MutationGate\Core\Php\Symbol;
use NightWorksIO\MutationGate\Core\Php\Unnamed;
use NightWorksIO\MutationGate\Core\Runner\LimitBounds;
use NightWorksIO\MutationGate\Core\Test\TestCases;

/**
 * The test files that judge a mutant Pest left uncovered. On a line that is
 * not executable: each test file that reads its value, and the test files a
 * coverage map of every file says cover each line of source that does, by
 * Pest's own selection rules; and the fallback of those that cover the
 * mutant's file. On the first line of a statement that spans more (see
 * StatementTail): the test files that cover its other lines. The scan
 * reads every file under the test directories and every file the map covers
 * or the run mutates, but chooses only the files Pest runs as test files:
 * those that hold a test the map names, and the files of test cases the
 * suite's config declares, whose tests may run no line the map can name
 * them by. Another file there, such as a helper or a fixture, is no test
 * file Pest runs, and run as one it fails. A read in such a helper chooses the
 * test files that name it (see Helpers), and is ambiguous.
 *
 * @internal
 */
final class Selector
{
    /** What separates the parts of the key a span's test files are kept by. */
    private const string BETWEEN = "\n";

    /** @var array<string, Paths> the test files whose tests run each span of lines asked about, by file and span */
    private array $covered = [];

    private function __construct(
        private readonly Project $project,
        private readonly Covering $coverage,
        private readonly TestFiles $tests,
        private readonly Helpers $helpers,
        private readonly Followed $followed,
        private readonly CoverageMap $map,
        private readonly Originals $originals,
        private readonly Codebase $codebase,
    ) {
    }

    public static function over(Project $project, Covering $coverage, Paths $mutated, TestCases $cases): self
    {
        $tests = new TestFiles($project, still: true);
        $listed = $tests->all();
        $sources = [];

        foreach ($listed as $test) {
            $sources[] = self::read($project, $test, test: true);
        }

        $map = $coverage->map($project);

        foreach ([...$map->files(), ...$mutated] as $file) {
            $sources[] = $listed->has($file) ? [] : self::read($project, $file, test: false);
        }

        $suite = $tests->holdingAny($map->tests())->and($cases->among($listed));
        $codebase = Codebase::of(...array_merge(...$sources));

        $originals = new Originals($project, $codebase);

        return new self(
            $project,
            $coverage,
            $tests,
            new Helpers($project, $listed, $suite),
            new Followed($codebase),
            $map,
            $originals,
            $codebase,
        );
    }

    /**
     * This scan, also over these mutated files where the codebase it read
     * holds none of them: a later chunk of the same shard scans its own
     * files alone, the codebase already read.
     */
    public function alsoOver(Paths $mutated): self
    {
        $sources = [];

        foreach ($mutated as $file) {
            $sources[] = $this->codebase->has($file) ? [] : self::read($this->project, $file, test: false);
        }

        $read = array_merge(...$sources);

        if ($read === []) {
            return $this;
        }

        $codebase = $this->codebase->with(...$read);

        return new self(
            $this->project,
            $this->coverage,
            $this->tests,
            $this->helpers,
            new Followed($codebase),
            $this->map,
            new Originals($this->project, $codebase),
            $codebase,
        );
    }

    /** A mutated file's original, scanned as the codebase read it; why it cannot be printed; or none. */
    public function original(Path $file): Original|CannotJudge|NotGiven
    {
        return $this->originals->of($file);
    }

    /**
     * Which test files judge a mutant whose first changed token stands at an
     * index of its file's source: by the value it changes, on a line that is
     * not executable; by the statement's other lines, on the first line of a
     * statement that spans more; by the lines of its arms, in the head of a
     * `match`; or none, where coverage speaks for its line and the mutant
     * stays uncovered.
     */
    public function judging(Source $source, int $changed): Choice|NotGiven
    {
        $symbol = $source->symbolAt($changed);

        return $symbol instanceof Executable
            ? $this->runningAfter($source, $changed)
            : $this->choose($symbol, $source->path());
    }

    /**
     * The map a run of these files opens on: its own, with the lines of each
     * value they declare covered by the tests that read it, and each line of
     * a match's arms by the tests of the arms after it too.
     */
    public function opened(Paths $files, CoverageMap $own): CoverageMap
    {
        return $this->armCoverage($files, $this->readCoverage($files, $own));
    }

    /** A map with the lines of each value these files declare covered by the tests that read it (see ReadCoverage). */
    public function readCoverage(Paths $files, CoverageMap $onto): CoverageMap
    {
        return new ReadCoverage($this, $this->codebase, $this->tests, $this->map)->onto($files, $onto);
    }

    /** A map with each line of a match's arms these files hold covered by the tests of the arms after it too. */
    public function armCoverage(Paths $files, CoverageMap $onto): CoverageMap
    {
        return new ArmCoverage($this->codebase)->onto($files, $onto);
    }

    /**
     * The trials of the mutant whose mutated copy of a file is kept at a
     * path, by the tests in these files: one, or parts that each fit under
     * the most the bounds allow (see TrialParts).
     *
     * @return non-empty-list<TrialRun>
     */
    public function trialsOf(Paths $files, Path $original, string $copy, LimitBounds $bounds): array
    {
        return TrialParts::under($this->tests, $this->map, $bounds)->of($files, $original, $copy);
    }

    /** Which test files judge a mutant of a file whose changed value a symbol names. */
    public function choose(Symbol|Unnamed $symbol, Path $file): Choice
    {
        $references = $this->followed->references($symbol);
        $reading = [];

        foreach ($references->sites() as $site) {
            $reading[] = $site->isInTest()
                ? $this->helpers->choosing($site->file())
                : $this->covering($site->file(), $site->line()->number(), $site->last()->number());
        }

        return Choice::of(
            Paths::union(...$reading),
            $this->coveringAnyLineOf($file),
            $references->isAmbiguous() || $this->helpers->readAny($references),
        );
    }

    /**
     * Which test files judge a mutant on an executable line by the lines that
     * run only after it: the statement's other lines, or the lines of the
     * arms of a `match` whose head it is in; none where there are none.
     */
    private function runningAfter(Source $source, int $changed): Choice|NotGiven
    {
        $tail = StatementTail::of($source, $changed);

        if ($tail instanceof StatementTail) {
            return $this->running($tail->first(), $tail->last(), $source->path());
        }

        $arms = MatchArms::of($source->tokens(), $changed);

        return $arms instanceof MatchArms ? $this->running($arms->first(), $arms->last(), $source->path()) : $arms;
    }

    /**
     * Which test files judge a mutant on a line coverage may not mark run,
     * by the lines that run only after it: those whose tests run any of
     * them; none where no test does, and the mutant stays uncovered.
     */
    private function running(Line $first, Line $last, Path $file): Choice|NotGiven
    {
        $tests = $this->covering($file, $first->number(), $last->number());

        return count($tests) === 0 ? NotGiven::value() : Choice::of($tests, Paths::none(), ambiguous: false);
    }

    /** The test files whose tests run any line of a file, worked out once. */
    private function coveringAnyLineOf(Path $file): Paths
    {
        $key = $file->value();

        if (! array_key_exists($key, $this->covered)) {
            $this->covered[$key] = $this->tests->holdingAny($this->map->testsCoveringFile($file));
        }

        return $this->covered[$key];
    }

    /** The test files whose tests run any line from the first to the last of a file, each span worked out once. */
    private function covering(Path $file, int $first, int $last): Paths
    {
        $key = implode(self::BETWEEN, [$file->value(), $first, $last]);

        if (! array_key_exists($key, $this->covered)) {
            $this->covered[$key] = $this->tests->holdingAny($this->coverage->testsCovering(
                DiskPath::of($this->project->absolute($file)),
                Line::of($first),
                Line::of($last),
            ));
        }

        return $this->covered[$key];
    }

    /**
     * The file at a path of the project, read for the scan, if it is there.
     *
     * @return list<Source>
     */
    private static function read(Project $project, Path $file, bool $test): array
    {
        $path = $project->absolute($file);
        $text = is_file($path) ? file_get_contents($path) : null;

        return is_string($text) ? [Source::read($file, Contents::of($text), $test)] : [];
    }
}
