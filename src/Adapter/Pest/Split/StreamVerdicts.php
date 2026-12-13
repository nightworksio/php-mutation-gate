<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Split;

use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_unique;

use Closure;

use function count;
use function explode;
use function file_get_contents;
use function is_array;
use function is_file;
use function json_decode;

use NightWorksIO\MutationGate\Adapter\Pest\Recording\KillerFile;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\OwnRunCause;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\Placed;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\RecordEvent;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\StreamCounts;
use Pest\Mutate\Event\Facade;
use Pest\Mutate\MutationTest;
use Pest\Mutate\Support\MutationTestResult;

use function sprintf;

/**
 * What a run's split streams found of each mutant (ADR-0117), read from
 * their results: a test a child failed or ended in, and the parent passed,
 * kills its mutant; a child its limit stopped in a test the parent passed
 * times it out; a mutant every child of passed every covering test the
 * stream reached it in, and whose covering tests the parent all passed,
 * survives. A mutant a covering test of did not run, failed in the parent,
 * forked nothing in or forked it nowhere in, whose child forked there wrote
 * nothing of how it came out, or whose file a stream loaded before serving
 * its schema, is left for its own run.
 *
 * @internal
 */
final class StreamVerdicts
{
    /** @var array<string, bool> whether the parent passed each test, by its id */
    private array $passed = [];

    private readonly StreamFallbacks $fallbacks;

    /** @var array<string, true> the mutants a stream loaded the file of before serving its schema */
    private array $unserved = [];

    /** @var array<string, true> the mutants whose site ran while a stream booted its application once */
    private array $booted = [];

    private readonly StreamForks $forks;

    /** @var array<string, array<string, true>> each test a child touched nondeterminism in, by mutant */
    private array $touched = [];

    /**
     * @var array<string, list<string>> the digest of the state each fork's call left, as its parent and its
     *                                 child wrote it, by mutant and test (H5)
     */
    private array $states = [];

    /** @var array<string, OwnRunCause> why the streams left each mutant they left for its own run, by mutant */
    private array $causes = [];

    private function __construct()
    {
        $this->fallbacks = new StreamFallbacks();
        $this->forks = new StreamForks();
    }

    public static function none(): self
    {
        return new self();
    }

    /** These verdicts, with what one stream's results say. */
    public function reading(string $results): self
    {
        $text = is_file($results) ? (string) file_get_contents($results) : '';

        foreach (explode("\n", $text) as $line) {
            $read = json_decode($line, associative: true);

            if (is_array($read)) {
                $this->take(StreamRead::of($read));
            }
        }

        return $this;
    }

    /**
     * Whether a test the parent passed, and a child of the mutant failed,
     * ended or overran, already decides it as killed or timed out.
     *
     * @param list<string> $covering the tests that cover it, by their ids
     */
    public function decides(string $mutant, array $covering): bool
    {
        return $this->firstEnding($mutant, $covering, static fn(ChildEnd $end): bool => $end->decides()) !== '';
    }

    /**
     * Whether a child of the mutant failed a covering test the parent
     * passed, which a first pass forking it at its cheapest one asks
     * (ADR-0187).
     *
     * @param list<string> $covering the tests that cover it, by their ids
     */
    public function kills(string $mutant, array $covering): bool
    {
        return $this->firstEnding($mutant, $covering, static fn(ChildEnd $end): bool => $end->kills()) !== '';
    }

    /** Whether a stream forked nothing in this test, or this mutant nowhere in it (ADR-0117, ADR-0175). */
    public function leaves(string $mutant, string $test): bool
    {
        return $this->fallbacks->leaves($mutant, $test);
    }

    /**
     * Gives a mutant its result, where the streams judged it, and announces
     * it as its own run's would be; leaves it untouched otherwise.
     *
     * @param list<string> $covering the tests that cover it, by their ids
     */
    public function give(string $mutant, MutationTest $test, array $covering): void
    {
        if ($this->runsItsOwn($mutant, $covering)) {
            return;
        }

        $events = Facade::instance();
        $killer = $this->firstEnding($mutant, $covering, static fn(ChildEnd $end): bool => $end->kills());

        if ($killer !== '') {
            $this->note($test, KillerFile::line(RecordEvent::Killed, $killer, Placed::unplaced(0)));
            $test->updateResult(MutationTestResult::Tested);
            $events->emitter()->mutationTested($test);

            return;
        }

        $overran = static fn(ChildEnd $end): bool => $end === ChildEnd::TimedOut;
        $timedOut = $this->firstEnding($mutant, $covering, $overran);

        if ($timedOut !== '') {
            $this->note($test, KillerFile::line(RecordEvent::Overran, $timedOut, Placed::unplaced(0)));
            $test->updateResult(MutationTestResult::Timeout);
            $events->emitter()->mutationTimedOut($test);

            return;
        }

        $this->note($test, '');
        $test->updateResult(MutationTestResult::Untested);
        $events->emitter()->mutationEscaped($test);
    }

    /**
     * Whether the streams leave a mutant for a run of its own: one whose
     * killer's test touched what a child shares with its parent, or one no
     * child killed or overran in whose covering tests a stream could not
     * fork, or whose child something other than its test killed (ADR-0117,
     * ADR-0349).
     *
     * @param list<string> $covering the tests that cover it, by their ids
     */
    public function runsItsOwn(string $mutant, array $covering): bool
    {
        $cause = $this->causeOf($mutant, $covering);

        unset($this->causes[$mutant]);

        if ($cause instanceof OwnRunCause) {
            $this->causes[$mutant] = $cause;
        }

        return $cause instanceof OwnRunCause;
    }

    /**
     * Gives a mutant no test executed in a run planned without a fresh map
     * its result: uncovered, announced as Pest's own run would (ADR-0135).
     */
    public function uncovered(MutationTest $test): void
    {
        $this->note($test, '');
        $test->updateResult(MutationTestResult::Uncovered);
        Facade::instance()->emitter()->mutationUncovered($test);
    }

    /**
     * The mutants whose site ran while a stream booted its application once,
     * which a second pass streams with a boot in every test.
     *
     * @return list<string>
     */
    public function booted(): array
    {
        return array_keys($this->booted);
    }

    /**
     * What the streams counted: how many forks read their state in parent
     * and child and how many of those found it alike (H5), and how many
     * mutants they left for runs of their own, by cause (ADR-0355).
     */
    public function counts(): StreamCounts
    {
        $read = array_filter($this->states, static fn(array $both): bool => count($both) === 2);
        $alike = array_filter($read, static fn(array $both): bool => count(array_unique($both)) === 1);
        $counts = StreamCounts::none()->withForkStates(count($read), count($alike));

        foreach ($this->causes as $cause) {
            $counts = $counts->withOwnRuns($cause->value, 1);
        }

        return $counts;
    }

    /**
     * The first covering test the parent passed in which a child of the
     * mutant came out as asked; '' where none did.
     *
     * @param list<string>             $covering
     * @param Closure(ChildEnd): bool $asked
     */
    private function firstEnding(string $mutant, array $covering, Closure $asked): string
    {
        foreach ($covering as $covered) {
            if ($this->passes($covered) && $asked($this->endOf($mutant, $covered))) {
                return $covered;
            }
        }

        return '';
    }

    /**
     * Why the streams leave a mutant for its own run; false where they judged it.
     *
     * @param list<string> $covering
     */
    private function causeOf(string $mutant, array $covering): OwnRunCause|false
    {
        $killer = $this->firstEnding($mutant, $covering, static fn(ChildEnd $end): bool => $end->kills());
        $late = static fn(ChildEnd $end): bool => $end === ChildEnd::TimedOut;
        $touched = array_key_exists($mutant, $this->touched) && array_key_exists($killer, $this->touched[$mutant]);

        return match (true) {
            $killer !== '' => $touched ? OwnRunCause::TouchedShared : false,
            $this->firstEnding($mutant, $covering, $late) !== '' => false,
            array_key_exists($mutant, $this->unserved) => OwnRunCause::Unserved,
            default => $this->coveredCause($mutant, $covering),
        };
    }

    /**
     * Why the first covering test that leaves the mutant for its own run
     * leaves it; false where none does.
     *
     * @param list<string> $covering
     */
    private function coveredCause(string $mutant, array $covering): OwnRunCause|false
    {
        foreach ($covering as $covered) {
            $cause = match (true) {
                ! $this->passes($covered) => OwnRunCause::NotPassed,
                $this->fallbacks->leaves($mutant, $covered) => OwnRunCause::Fallback,
                $this->endOf($mutant, $covered) === ChildEnd::Lost => OwnRunCause::Lost,
                default => null,
            };

            if ($cause !== null) {
                return $cause;
            }
        }

        return false;
    }

    private function passes(string $test): bool
    {
        return array_key_exists($test, $this->passed) && $this->passed[$test];
    }

    private function endOf(string $mutant, string $test): ChildEnd
    {
        return $this->forks->endOf($mutant, $test);
    }

    private function take(StreamRead $read): void
    {
        $this->fallbacks->take($read);
        $this->forks->take($read);
        $this->takeWhole($read);
        $this->takeFork($read);
    }

    /** What a line says of a test, or of a mutant, as a whole. */
    private function takeWhole(StreamRead $read): void
    {
        if ($read->kind === StreamLine::PARENT) {
            $earlier = ! array_key_exists($read->test, $this->passed) || $this->passed[$read->test];
            $this->passed[$read->test] = $read->passed && $earlier;
        }

        if ($read->kind === StreamLine::UNSERVED) {
            $this->unserved[$read->mutant] = true;
        }

        if ($read->kind === StreamLine::BOOTED) {
            $this->booted[$read->mutant] = true;
        }
    }

    /** What a line says of a fork: what its child touched, and the state it left. */
    private function takeFork(StreamRead $read): void
    {
        if ($read->touched) {
            $this->touched[$read->mutant][$read->test] = true;
        }

        if ($read->kind === StreamLine::STATE) {
            $this->states[sprintf('%s %s', $read->mutant, $read->test)][] = $read->digest;
        }
    }

    /** Writes that a stream judged the mutant, and this line, to its killer file, which Pest's own process takes. */
    private function note(MutationTest $test, string $line): void
    {
        Noted::of($test, sprintf('%s%s', KillerFile::streamed(), $line));
    }
}
