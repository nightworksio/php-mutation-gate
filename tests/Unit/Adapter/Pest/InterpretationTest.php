<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\Bridges;
use NightWorksIO\MutationGate\Adapter\Pest\Ceiling;
use NightWorksIO\MutationGate\Adapter\Pest\CoverageFile;
use NightWorksIO\MutationGate\Adapter\Pest\Diff;
use NightWorksIO\MutationGate\Adapter\Pest\Interpretation;
use NightWorksIO\MutationGate\Adapter\Pest\Patching;
use NightWorksIO\MutationGate\Adapter\Pest\PestStatus;
use NightWorksIO\MutationGate\Adapter\Pest\PlannedMutant;
use NightWorksIO\MutationGate\Adapter\Pest\Project;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\Placed;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\Recorder;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\RecordEvent;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\RecordLine;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\StreamCounts;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Cost\Route;
use NightWorksIO\MutationGate\Core\File\DiskPath;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Mutant\Ended;
use NightWorksIO\MutationGate\Core\Mutant\Evidence;
use NightWorksIO\MutationGate\Core\Mutant\Evidences;
use NightWorksIO\MutationGate\Core\Mutant\Location;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\Mutation;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\OrderDigest;
use NightWorksIO\MutationGate\Core\Mutant\OutOfTime;
use NightWorksIO\MutationGate\Core\Mutant\Prefix;
use NightWorksIO\MutationGate\Core\Mutant\Reason;
use NightWorksIO\MutationGate\Core\Mutant\TestShare;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Runner\MemoryCap;
use NightWorksIO\MutationGate\Core\Runner\MemoryUnit;
use NightWorksIO\MutationGate\Core\Runner\MutationResult;
use NightWorksIO\MutationGate\Core\Runner\Overrun;
use NightWorksIO\MutationGate\Core\Runner\Ran;
use NightWorksIO\MutationGate\Core\Test\Group;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Test\WholeSuite;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Time\Unmeasured;
use NightWorksIO\MutationGate\Core\Verdict\Warning;
use NightWorksIO\MutationGate\Core\Verdict\Warnings;
use NightWorksIO\MutationGate\Mutator\Engine\Enabled;
use NightWorksIO\MutationGate\Mutator\MutatorSet;
use NightWorksIO\MutationGate\Tests\Support\CoverageMaps;
use NightWorksIO\MutationGate\Tests\Support\Mutators\RemoveEcho;
use NightWorksIO\MutationGate\Tests\Support\PestRun;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use Pest\Mutate\Mutators\Arithmetic\MinusToPlus;
use Pest\Mutate\Mutators\Arithmetic\PlusToMinus;

afterEach(function (): void {
    Scratch::sweep();
});

const INTERPRETED_PLUS = PlusToMinus::class;

const INTERPRETED_MINUS = MinusToPlus::class;

const INTERPRETED_SUMMARY = "\n  Mutations: 1 untested, 2 uncovered, 1 pending, 1 timeout, 1 tested\n";

/** A test Pest's filter can name, and one it cannot. */
const INTERPRETED_TESTS = ['P\Tests\MoneySpec::__pest_evaluable_it_adds', 'LegacySpec::decrements'];

/**
 * A project, the results file of a run in it, and the opening run's map beside it.
 *
 * @param array<positive-int, list<int<0, max>>> $money  the tests on each line of src/Money.php, by index
 * @param array<positive-int, list<int<0, max>>> $legacy the tests on each line of legacy/Legacy.php
 *
 * @return array{Project, string, string}
 */
function interpretedRun(array $money, array $legacy): array
{
    $root = (string) realpath(Scratch::directory());
    $project = Project::at($root, Paths::of(Path::of('tests')), Path::of('.mutation-gate'), Path::of('vendor'));
    $fresh = $project->freshResults();
    $results = is_string($fresh) ? $fresh : '';
    $long = sprintf('P\Tests\LongSpec::__pest_evaluable_%s', str_repeat('x', Ceiling::BYTES));
    CoverageMaps::write(
        sprintf('%s.coverage.php', $results),
        sprintf('%s/', $root),
        ['src/Money.php' => $money, 'legacy/Legacy.php' => $legacy],
        [...INTERPRETED_TESTS, $long],
        [],
    );

    return [$project, $results, $root];
}

/** The changes the runs below make, each removed line and the line that replaces it. */
const INTERPRETED_CHANGES = [
    'ab' => ['return $a + $b;', 'return $a - $b;', INTERPRETED_PLUS],
    'cd' => ['return $c + $d;', 'return $c - $d;', INTERPRETED_PLUS],
    'ef' => ['return $e + $f;', 'return $e - $f;', INTERPRETED_PLUS],
    'amount' => ['return $amount - 1;', 'return $amount + 1;', INTERPRETED_MINUS],
];

/** A mutant as the plugin plans it, at a file of the project and a line. */
$plan = static function (string $root, string $id, string $where, string $change): string {
    [$file, $line] = explode(':', $where);
    [$removed, $added, $mutator] = INTERPRETED_CHANGES[$change];

    return PestRun::planned($id, sprintf('%s/%s', $root, $file), (int) $line, $mutator, $removed, $added);
};

/** The gate's record of a planned mutant: where, what, its status and how long it ran. */
$mutant = static function (
    string $id,
    string $where,
    string $change,
    MutantStatus $status,
    float $seconds = 0.0,
    int $occurrence = 0,
): Mutant {
    [$file, $line] = explode(':', $where);
    [$removed, $added, $mutator] = INTERPRETED_CHANGES[$change];
    $diff = Diff::fromPest(sprintf("\n  <fg=red>-        %s</>\n  <fg=green>+        %s</>\n", $removed, $added));
    $path = Path::of($file);

    return Mutant::of(
        MutantId::hash($path, $mutator, $diff, $occurrence),
        $id,
        Location::of($path, Line::of((int) $line), Line::of((int) $line)),
        Mutation::of($mutator, MutatorFamily::Arithmetic, $diff),
        $status,
        $seconds > 0.0 ? Seconds::of($seconds) : Unmeasured::duration(),
    );
};

/**
 * What the plugin writes of a run with six mutants, one of each status, one of them covered by a test Pest cannot name,
 * each finished in the order it was planned, as the plugin writes them.
 *
 * @return list<array<string, mixed>>
 */
$six = static fn(string $root): array => [
    $plan($root, 'n2', 'src/Money.php:21', 'amount'),
    $plan($root, 'n1', 'src/Money.php:11', 'ab'),
    $plan($root, 'n3', 'src/Money.php:40', 'ab'),
    $plan($root, 'n4', 'src/Money.php:50', 'cd'),
    $plan($root, 'n5', 'legacy/Legacy.php:11', 'amount'),
    $plan($root, 'n6', 'src/Money.php:60', 'ef'),
    PestRun::made(6),
    PestRun::outcome('n1', PestStatus::Tested),
    PestRun::killed('n1', INTERPRETED_TESTS[0]),
    PestRun::finished('n2', PestStatus::Uncovered, 0.0),
    PestRun::finished('n1', PestStatus::Tested, 0.25),
    PestRun::finished('n3', PestStatus::Untested, 0.5),
    PestRun::finished('n4', PestStatus::Timeout, 5.0),
    PestRun::finished('n5', PestStatus::Uncovered, 0.0),
    PestRun::finished('n6', PestStatus::None, 0.0),
    PestRun::end(),
];

/** The interpretation of a run in a project, with pest:patch off. */
$read = static fn(Project $project, Ran $ran, string $results): MutationResult|CannotJudge
    => new Interpretation($project, Patching::off(), MemoryCap::standard())->of($ran, $results, CoverageFile::at(Recorder::coverageBeside($results)));

it('reads a finished run by file and line, with a killer and a timeout\'s limit', function () use ($mutant, $six, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 21 => [], 40 => [0]], [11 => [1]]);
    PestRun::write($results, $six($root));
    $unselected = Reason::that(
        "Pest's --filter cannot select LegacySpec::decrements, so Pest cannot run it against this mutant.",
    );

    expect($read($project, Ran::finished(succeeded: true, output: INTERPRETED_SUMMARY), $results))
        ->toEqual(MutationResult::of(Mutants::of(
            $mutant('n5', 'legacy/Legacy.php:11', 'amount', MutantStatus::Unjudged)->because($unselected),
            $mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::Killed, 0.25)
                ->killedBy(TestIds::of(TestId::of(INTERPRETED_TESTS[0]))),
            $mutant('n2', 'src/Money.php:21', 'amount', MutantStatus::Uncovered),
            $mutant('n3', 'src/Money.php:40', 'ab', MutantStatus::Survived, 0.5, 1),
            $mutant('n4', 'src/Money.php:50', 'cd', MutantStatus::TimedOut, 5.0)->withLimit(Seconds::of(6.0)),
            $mutant('n6', 'src/Money.php:60', 'ef', MutantStatus::Unjudged),
        ), 0));
});

it('judges a twin Pest kept out of its run as the mutant whose mutated copy it shares, in no time', function () use ($mutant, $plan, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0]], []);
    $twin = PlannedMutant::of(
        't1',
        DiskPath::of(sprintf('%s/src/Money.php', $root)),
        Line::of(11),
        Line::of(11),
        INTERPRETED_MINUS,
        PestRun::mutant('n1', 'src/Money.php', 11, INTERPRETED_PLUS, 'return $a + $b;', 'return $a - $b;')->diff(),
        DiskPath::of(PestRun::mutated('n1')),
    );
    PestRun::write($results, [
        $plan($root, 'n1', 'src/Money.php:11', 'ab'),
        rtrim(RecordLine::planned($twin, RecordEvent::Twin), "\n"),
        PestRun::made(1),
        PestRun::killed('n1', INTERPRETED_TESTS[0]),
        PestRun::finished('n1', PestStatus::Tested, 0.25),
        PestRun::end(),
    ]);
    $killers = TestIds::of(TestId::of(INTERPRETED_TESTS[0]));
    $original = $mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::Killed, 0.25)->killedBy($killers);
    $diff = $original->mutation()->diff();

    expect($read($project, Ran::finished(succeeded: true, output: "\n  Mutations: 1 tested\n"), $results))
        ->toEqual(MutationResult::of(Mutants::of(
            $original,
            Mutant::of(
                MutantId::hash(Path::of('src/Money.php'), INTERPRETED_MINUS, $diff, 0),
                't1',
                $original->location(),
                Mutation::of(INTERPRETED_MINUS, MutatorFamily::Arithmetic, $diff),
                MutantStatus::Killed,
                Seconds::of(0.0),
            )->killedBy($killers),
        ), 0));
});

it('says a timed-out mutant\'s run was stopped at its silence limit where the run recorded it', function () use ($mutant, $six, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 21 => [], 40 => [0]], [11 => [1]]);
    $lines = $six($root);
    array_splice($lines, -1, 0, [PestRun::silent('n4', 6.0)]);
    PestRun::write($results, $lines);
    $result = $read($project, Ran::finished(succeeded: true, output: INTERPRETED_SUMMARY), $results);
    $timedOut = array_values(array_filter(
        $result instanceof MutationResult ? [...$result->mutants()] : [],
        static fn(Mutant $each): bool => $each->status() === MutantStatus::TimedOut,
    ));

    expect($timedOut)->toEqual([
        $mutant('n4', 'src/Money.php:50', 'cd', MutantStatus::TimedOut, 5.0)
            ->withLimit(Seconds::of(6.0))
            ->because(Reason::silent(Seconds::of(6.0))),
    ]);
});

it('says which test of a timed-out mutant\'s run ran past its own limit where the run recorded it', function () use ($mutant, $six, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 21 => [], 40 => [0]], [11 => [1]]);
    $lines = $six($root);
    array_splice($lines, -1, 0, [PestRun::silent('n4', 3.0, TestId::of('MoneyTest::adds'))]);
    PestRun::write($results, $lines);
    $result = $read($project, Ran::finished(succeeded: true, output: INTERPRETED_SUMMARY), $results);
    $timedOut = array_values(array_filter(
        $result instanceof MutationResult ? [...$result->mutants()] : [],
        static fn(Mutant $each): bool => $each->status() === MutantStatus::TimedOut,
    ));

    expect($timedOut)->toEqual([
        $mutant('n4', 'src/Money.php:50', 'cd', MutantStatus::TimedOut, 5.0)
            ->withLimit(Seconds::of(6.0))
            ->because(Reason::overran(TestId::of('MoneyTest::adds'), Seconds::of(3.0))),
    ]);
});

it('says which test a stream stopped a child of a timed-out mutant in where the stream recorded it', function () use ($mutant, $six, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 21 => [], 40 => [0]], [11 => [1]]);
    $lines = $six($root);
    array_splice($lines, -1, 0, [PestRun::overran('n4', TestId::of('MoneyTest::adds'))]);
    PestRun::write($results, $lines);
    $result = $read($project, Ran::finished(succeeded: true, output: INTERPRETED_SUMMARY), $results);
    $timedOut = array_values(array_filter(
        $result instanceof MutationResult ? [...$result->mutants()] : [],
        static fn(Mutant $each): bool => $each->status() === MutantStatus::TimedOut,
    ));

    expect($timedOut)->toEqual([
        $mutant('n4', 'src/Money.php:50', 'cd', MutantStatus::TimedOut, 5.0)
            ->withLimit(Seconds::of(6.0))
            ->because(Reason::overranStreamed(TestId::of('MoneyTest::adds'))),
    ]);
});

it('keeps what a stopped run judged, with limits, and leaves the rest unjudged by the deadline that stopped it', function () use ($mutant, $plan, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0]], []);
    PestRun::write($results, [
        $plan($root, 'n1', 'src/Money.php:11', 'ab'),
        $plan($root, 'n2', 'src/Money.php:12', 'cd'),
        $plan($root, 'n3', 'src/Money.php:13', 'ef'),
        PestRun::made(3),
        PestRun::outcome('n1', PestStatus::Tested),
        PestRun::outcome('n2', PestStatus::Timeout),
    ]);

    expect($read($project, Ran::stopped('half a run'), $results))->toEqual(MutationResult::of(Mutants::of(
        $mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::Killed),
        $mutant('n2', 'src/Money.php:12', 'cd', MutantStatus::TimedOut)->withLimit(Seconds::of(6.0)),
        $mutant('n3', 'src/Money.php:13', 'ef', MutantStatus::Unjudged)->unjudged(OutOfTime::BeforeRunning),
    ), 0));
});

it('reads a mutant Pest timed out after its own process recorded a failing test as killed by it', function () use ($mutant, $plan, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 12 => [0]], []);
    PestRun::write($results, [
        $plan($root, 'n1', 'src/Money.php:11', 'ab'),
        $plan($root, 'n2', 'src/Money.php:12', 'cd'),
        PestRun::made(2),
        PestRun::killed('n1', INTERPRETED_TESTS[0]),
        PestRun::finished('n1', PestStatus::Timeout, 5.0),
        PestRun::finished('n2', PestStatus::Timeout, 5.0),
        PestRun::end(),
    ]);

    expect($read($project, Ran::finished(succeeded: true, output: "\n  Mutations: 2 timeout\n"), $results))
        ->toEqual(MutationResult::of(Mutants::of(
            $mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::Killed, 5.0)
                ->killedBy(TestIds::of(TestId::of(INTERPRETED_TESTS[0]))),
            $mutant('n2', 'src/Money.php:12', 'cd', MutantStatus::TimedOut, 5.0)->withLimit(Seconds::of(6.0)),
        ), 0));
});

it('cannot judge a run stopped while the plugin wrote the mutants Pest made, saying the deadline stopped it', function () use ($plan, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0]], []);
    PestRun::write($results, [$plan($root, 'n1', 'src/Money.php:11', 'ab')]);

    expect($read($project, Ran::stopped('half a run'), $results))
        ->toEqual(CannotJudge::atTheDeadline('Pest was stopped at its deadline before it had made its mutants.'));
});

it('cannot judge a run stopped before Pest made its mutants, saying so where the deadline stopped it and not where its silence limit did', function (Ran $ran, bool $atTheDeadline) use ($read): void {
    [$project, $results] = interpretedRun([], []);
    PestRun::write($results, []);
    $said = $read($project, $ran, $results);

    expect($said)->toBeInstanceOf(CannotJudge::class)
        ->and($said instanceof CannotJudge ? [$said->why(), $said->isAtTheDeadline()] : $said)
        ->toBe(['Pest was stopped at its deadline before it had made its mutants.', $atTheDeadline]);
})->with([
    'at the deadline' => [fn(): Ran => Ran::stopped('opening'), true],
    'at its silence limit' => [fn(): Ran => Ran::silenced('opening'), false],
]);

it('says the deadline stopped a run that wrote no records, and nothing of one that failed without them', function (Ran $ran, bool $atTheDeadline) use ($read): void {
    [$project, $results] = interpretedRun([], []);
    is_file($results) ? unlink($results) : null;
    $said = $read($project, $ran, $results);

    expect($said instanceof CannotJudge && $said->isAtTheDeadline())->toBe($atTheDeadline)
        ->and($said)->toBeInstanceOf(CannotJudge::class);
})->with([
    'stopped at the deadline' => [fn(): Ran => Ran::stopped('opening'), true],
    'failed' => [fn(): Ran => Ran::finished(succeeded: false, output: 'broken'), false],
]);

it('cannot judge a run that failed, with what Pest said', function () use ($read): void {
    [$project, $results] = interpretedRun([], []);
    PestRun::write($results, []);

    expect($read($project, Ran::finished(succeeded: false, output: 'Tests: 1 failed'), $results))
        ->toEqual(CannotJudge::because("Pest's mutation run failed. Pest said:\nTests: 1 failed"));
});

it('leaves what a crashed run had not killed for a later wave, keeps its kills, and warns how its process ended', function () use ($six, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 21 => [], 40 => [0]], [11 => [1]]);
    PestRun::write($results, array_slice($six($root), 0, -2));
    $result = $read($project, Ran::signalled(9, 'x.'), $results);
    $told = [];

    foreach ($result instanceof MutationResult ? $result->mutants() : [] as $each) {
        $reason = $each->reason();
        $told[$each->nativeId()] = $reason instanceof Reason && $reason->outOfTime() === OutOfTime::Crashed
            ? 'crashed'
            : $each->status()->value;
    }

    expect($told['n1'] ?? '')->toBe(MutantStatus::Killed->value)
        ->and($told['n3'] ?? '')->toBe('crashed')
        ->and($told['n6'] ?? '')->toBe('crashed')
        ->and($result instanceof MutationResult && $result->hasCrashed())->toBeTrue()
        ->and($result instanceof MutationResult ? array_map(static fn(Warning $warning): string => $warning->text(), [...$result->warnings()]) : [])
        ->toContain("The mutation run crashed, so the mutants it had not killed run again.\nPest's mutation run failed (ended by signal 9, exit code 137). Pest said:\nx.");
});

it('warns that the system killed a crashed run for memory, and leaves what it had not killed for a later wave', function () use ($six, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 21 => [], 40 => [0]], [11 => [1]]);
    PestRun::write($results, array_slice($six($root), 0, -2));
    $result = $read($project, Ran::signalled(9, 'x.', killedForMemory: true), $results);

    expect($result instanceof MutationResult && $result->hasCrashed())->toBeTrue()
        ->and($result instanceof MutationResult ? array_map(static fn(Warning $warning): string => $warning->text(), [...$result->warnings()]) : [])
        ->toContain(
            "The mutation run crashed, so the mutants it had not killed run again.\nThe system killed Pest's mutation run for memory "
            . "(ended by signal 9, exit code 137), so the run did not finish: its processes\ntogether held more than processes.memory "
            . "lets the runs the gate starts hold. Pest said:\nx.",
        );
});

it('reads no run its pool halted as crashed', function () use ($six, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 21 => [], 40 => [0]], [11 => [1]]);
    PestRun::write($results, array_slice($six($root), 0, -2));
    $result = $read($project, Ran::halted('x.'), $results);

    expect($result instanceof MutationResult && $result->hasCrashed())->toBeFalse();
});

it('cannot judge a run that failed before it made its mutants, saying how its process ended', function () use ($read): void {
    [$project, $results] = interpretedRun([], []);
    PestRun::write($results, []);

    expect($read($project, Ran::exited(255, 'x.'), $results))
        ->toEqual(CannotJudge::because("Pest's mutation run failed (exit code 255). Pest said:\nx."))
        ->and($read($project, Ran::signalled(11, 'x.'), $results))
        ->toEqual(CannotJudge::because("Pest's mutation run failed (ended by signal 11, exit code 139). Pest said:\nx."))
        ->and($read($project, Ran::signalled(9, 'x.', killedForMemory: true), $results))
        ->toEqual(CannotJudge::because(
            "The system killed Pest's mutation run for memory (ended by signal 9, exit code 137), so the run did not finish: "
            . "its processes\ntogether held more than processes.memory lets the runs the gate starts hold. Pest said:\nx.",
        ));
});

it('reads a kill whose own process ran out of exactly the gate\'s cap as out of memory, with the cap, and no other', function () use (
    $mutant,
    $plan,
): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 12 => [0], 13 => [0]], []);
    $cap = MemoryCap::of(64, MemoryUnit::Megabytes);
    PestRun::write($results, [
        $plan($root, 'n1', 'src/Money.php:11', 'ab'),
        $plan($root, 'n2', 'src/Money.php:12', 'cd'),
        $plan($root, 'n3', 'src/Money.php:13', 'ef'),
        PestRun::made(3),
        PestRun::exhausted('n1', MemoryCap::of(67108864, MemoryUnit::Bytes)),
        PestRun::exhausted('n2', MemoryCap::of(128, MemoryUnit::Megabytes)),
        PestRun::exhausted('n3', MemoryCap::of(64, MemoryUnit::Megabytes)),
        PestRun::finished('n1', PestStatus::Tested, 0.25),
        PestRun::finished('n2', PestStatus::Tested, 0.25),
        PestRun::finished('n3', PestStatus::Untested, 0.25),
        PestRun::end(),
    ]);
    $ran = Ran::finished(succeeded: true, output: "\n  Mutations: 1 untested, 2 tested\n");

    expect(new Interpretation($project, Patching::off(), $cap)->of($ran, $results, CoverageFile::at(Recorder::coverageBeside($results))))
        ->toEqual(MutationResult::of(Mutants::of(
            $mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::OutOfMemory, 0.25)->withLimit($cap),
            $mutant('n2', 'src/Money.php:12', 'cd', MutantStatus::Killed, 0.25),
            $mutant('n3', 'src/Money.php:13', 'ef', MutantStatus::Survived, 0.25),
        ), 0));
});

it('leaves unjudged a mutant whose own process had loaded its file before the mutant was in place, whatever Pest made of it', function () use (
    $mutant,
    $plan,
    $read,
): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 12 => [0]], []);
    PestRun::write($results, [
        $plan($root, 'n1', 'src/Money.php:11', 'ab'),
        $plan($root, 'n2', 'src/Money.php:12', 'cd'),
        PestRun::made(2),
        PestRun::preloaded('n1'),
        PestRun::finished('n1', PestStatus::Untested, 0.25),
        PestRun::finished('n2', PestStatus::Untested, 0.25),
        PestRun::end(),
    ]);
    $preloaded = Reason::that('src/Money.php was loaded before the mutant was in place, so its tests ran the original code');

    expect($read($project, Ran::finished(succeeded: true, output: "\n  Mutations: 2 untested\n"), $results))
        ->toEqual(MutationResult::of(Mutants::of(
            $mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::Unjudged, 0.25)->because($preloaded),
            $mutant('n2', 'src/Money.php:12', 'cd', MutantStatus::Survived, 0.25),
        ), 0));
});

it('reads a mutant its shard\'s part of the test files left to another part as not reached, and keeps how much of its covering tests each other part held', function () use (
    $mutant,
    $plan,
    $read,
): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 12 => [0], 13 => [0], 14 => [0]], []);
    PestRun::write($results, [
        $plan($root, 'n1', 'src/Money.php:11', 'ab'),
        $plan($root, 'n2', 'src/Money.php:12', 'cd'),
        $plan($root, 'n3', 'src/Money.php:13', 'ef'),
        $plan($root, 'n4', 'src/Money.php:14', 'amount'),
        PestRun::made(4),
        PestRun::marked('n1', RecordEvent::Unreached),
        PestRun::finished('n1', PestStatus::Untested, 0.0),
        PestRun::marked('n2', RecordEvent::Streamed),
        PestRun::marked('n2', RecordEvent::OwnedPart),
        PestRun::finished('n2', PestStatus::Untested, 0.25),
        PestRun::marked('n3', RecordEvent::Streamed),
        PestRun::marked('n3', RecordEvent::SecondPass),
        PestRun::marked('n3', RecordEvent::OtherPart),
        PestRun::finished('n3', PestStatus::Untested, 0.25),
        PestRun::finished('n4', PestStatus::Untested, 0.25),
        PestRun::end(),
    ]);
    $result = $read($project, Ran::finished(succeeded: true, output: "\n  Mutations: 4 untested\n"), $results);
    $mutants = $result instanceof MutationResult ? [...$result->mutants()] : [];
    $share = static fn(int $at): TestShare => $result instanceof MutationResult
        ? $result->evidence()->of($mutants[$at]->id())->share()
        : TestShare::All;

    expect(array_map(static fn(Mutant $judged): MutantStatus => $judged->status(), $mutants))
        ->toBe([MutantStatus::NotReached, MutantStatus::Survived, MutantStatus::Survived, MutantStatus::Survived])
        ->and($mutants[0])->toEqual($mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::NotReached))
        ->and([$share(0), $share(1), $share(2), $share(3)])
        ->toBe([TestShare::All, TestShare::OwnedPart, TestShare::OtherPart, TestShare::All])
        ->and($result instanceof MutationResult && $result->evidence()->of($mutants[1]->id())->isStreamed())->toBeTrue()
        ->and(array_map(
            static fn(Mutant $judged): Route|NotGiven => $result instanceof MutationResult
                ? $result->evidence()->of($judged->id())->route()
                : NotGiven::value(),
            $mutants,
        ))->toEqual([NotGiven::value(), Route::StreamFirstPass, Route::StreamSecondPass, NotGiven::value()]);
});

it('reads a mutant its shard\'s part left to another part as not reached, whatever its covering tests\' filter could select', function () use (
    $mutant,
    $plan,
    $read,
): void {
    [$project, $results, $root] = interpretedRun([11 => [0]], [11 => [1]]);
    PestRun::write($results, [
        $plan($root, 'n5', 'legacy/Legacy.php:11', 'amount'),
        $plan($root, 'n1', 'src/Money.php:11', 'ab'),
        PestRun::made(2),
        PestRun::marked('n5', RecordEvent::Unreached),
        PestRun::finished('n5', PestStatus::Untested, 0.0),
        PestRun::marked('n1', RecordEvent::Unreached),
        PestRun::finished('n1', PestStatus::Untested, 0.0),
        PestRun::end(),
    ]);

    expect($read($project, Ran::finished(succeeded: true, output: "\n  Mutations: 2 untested\n"), $results))
        ->toEqual(MutationResult::of(Mutants::of(
            $mutant('n5', 'legacy/Legacy.php:11', 'amount', MutantStatus::NotReached),
            $mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::NotReached),
        ), 0));
});

it('leaves unjudged a survivor whose own processes ran no test, and judges every other as Pest did', function () use (
    $mutant,
    $plan,
    $read,
): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 12 => [0], 13 => [0], 14 => [0]], []);
    PestRun::write($results, [
        $plan($root, 'n1', 'src/Money.php:11', 'ab'),
        $plan($root, 'n2', 'src/Money.php:12', 'cd'),
        $plan($root, 'n3', 'src/Money.php:13', 'ef'),
        $plan($root, 'n4', 'src/Money.php:14', 'amount'),
        PestRun::made(4),
        PestRun::ran('n1', 0),
        PestRun::ran('n2', 0),
        PestRun::ran('n2', 3),
        PestRun::ran('n4', 0),
        PestRun::finished('n1', PestStatus::Untested, 0.25),
        PestRun::finished('n2', PestStatus::Untested, 0.25),
        PestRun::finished('n3', PestStatus::Untested, 0.25),
        PestRun::finished('n4', PestStatus::Tested, 0.25),
        PestRun::end(),
    ]);

    expect($read($project, Ran::finished(succeeded: true, output: "\n  Mutations: 3 untested, 1 tested\n"), $results))
        ->toEqual(MutationResult::of(Mutants::of(
            $mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::Unjudged, 0.25)->because(Reason::that('its own run ran no test')),
            $mutant('n2', 'src/Money.php:12', 'cd', MutantStatus::Survived, 0.25),
            $mutant('n3', 'src/Money.php:13', 'ef', MutantStatus::Survived, 0.25),
            $mutant('n4', 'src/Money.php:14', 'amount', MutantStatus::Killed, 0.25),
        ), 0));
});

it('cannot judge a run whose own process ran out of the gate\'s cap, and says to raise it', function (): void {
    [$project, $results] = interpretedRun([], []);
    PestRun::write($results, []);
    $said = 'PHP Fatal error:  Allowed memory size of 67108864 bytes exhausted (tried to allocate 4096 bytes)';
    $ran = Ran::finished(succeeded: false, output: $said);
    $coverage = CoverageFile::at(Recorder::coverageBeside($results));

    expect(new Interpretation($project, Patching::off(), MemoryCap::of(64, MemoryUnit::Megabytes))->of($ran, $results, $coverage))
        ->toEqual(CannotJudge::because(sprintf(
            "Pest ran out of the 64M memory cap in its own process, so the run did not finish. %s Pest said:\n%s",
            'Raise runner.memory; doctor --measure says what the suite needs.',
            $said,
        )))
        ->and(new Interpretation($project, Patching::off(), MemoryCap::of(128, MemoryUnit::Megabytes))->of($ran, $results, $coverage))
        ->toEqual(CannotJudge::because(sprintf("Pest's mutation run failed. Pest said:\n%s", $said)));
});

it('judges a run that reached its end though a minimum score failed it', function () use ($six, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 21 => [], 40 => [0]], [11 => [1]]);
    PestRun::write($results, $six($root));

    $failed = $read($project, Ran::finished(succeeded: false, output: INTERPRETED_SUMMARY), $results);

    expect($failed)->toBeInstanceOf(MutationResult::class)
        ->and($failed)->toEqual($read($project, Ran::finished(succeeded: true, output: INTERPRETED_SUMMARY), $results));
});

it('cannot judge a run whose plugin wrote nothing', function () use ($read): void {
    [$project, $results] = interpretedRun([], []);

    expect($read($project, Ran::finished(succeeded: true, output: INTERPRETED_SUMMARY), $results))
        ->toEqual(CannotJudge::because(sprintf(
            'Pest wrote no results to %s. Is pestphp/pest-plugin allowed to run in composer.json?',
            $results,
        )));
});

it('cannot judge a run stopped before its plugin wrote anything, saying what stopped it', function (Ran $ran, string $stopped) use ($read): void {
    [$project, $results] = interpretedRun([], []);
    $unread = sprintf('Pest wrote no results to %s. Is pestphp/pest-plugin allowed to run in composer.json?', $results);

    expect($read($project, $ran, $results))->toEqual(CannotJudge::because(sprintf('%s %s', $stopped, $unread)));
})->with([
    'at its silence limit' => [
        fn(): Ran => Ran::silenced('quiet'),
        "No test of Pest's mutation run finished for its silence limit, so the gate stopped it.",
    ],
    'at a test\'s own limit' => [
        fn(): Ran => Ran::overran(Overrun::of(TestId::of('Money::adds'), Seconds::of(3.0)), 'quiet'),
        "Pest's test Money::adds ran past 3s, its own limit, so the gate stopped its mutation run.",
    ],
]);

it('cannot judge a finished run that printed no summary', function () use ($six, $read): void {
    [$project, $results, $root] = interpretedRun([], []);
    PestRun::write($results, $six($root));

    $ran = Ran::finished(succeeded: true, output: 'no summary');

    expect($read($project, $ran, $results))->toEqual(CannotJudge::because(
        "Pest printed no Mutations: summary, so its mutation run did not finish. Pest said:\nno summary",
    ));
});

it('cannot judge records that do not add up to Pest\'s own summary', function () use ($six, $read): void {
    [$project, $results, $root] = interpretedRun([], []);
    PestRun::write($results, $six($root));
    $summary = "  Mutations: 2 untested, 2 uncovered, 1 pending, 1 timeout, 0 tested\n";

    expect($read($project, Ran::finished(succeeded: true, output: $summary), $results))->toEqual(CannotJudge::because(
        sprintf("Pest's records of its mutants do not add up to its summary. Pest said:\n%s", $summary),
    ));
});

it('judges each of the mutants Pest gives one id, as two changes that leave the same source share it, with no evidence of either kill', function () use ($mutant, $plan, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0]], []);
    PestRun::write($results, [
        $plan($root, 'same', 'src/Money.php:11', 'ab'),
        $plan($root, 'same', 'src/Money.php:11', 'ab'),
        PestRun::made(2),
        PestRun::killedAt('same', INTERPRETED_TESTS[0], Placed::at(1, OrderDigest::of(TestId::of(INTERPRETED_TESTS[0]))->value(), 7)),
        PestRun::ended('same', Ended::of(1, signalled: false, printed: 'FAILED')),
        PestRun::finished('same', PestStatus::Tested, 0.25),
        PestRun::finished('same', PestStatus::Untested, 0.5),
        PestRun::end(),
    ]);

    expect($read($project, Ran::finished(succeeded: true, output: '  Mutations: 1 untested, 1 tested'), $results))
        ->toEqual(MutationResult::of(Mutants::of(
            $mutant('same', 'src/Money.php:11', 'ab', MutantStatus::Killed, 0.25)
                ->killedBy(TestIds::of(TestId::of(INTERPRETED_TESTS[0]))),
            $mutant('same', 'src/Money.php:11', 'ab', MutantStatus::Survived, 0.5, 1),
        ), 0));
});

it('gives the evidence of each kill: how far its run went, keyed by the test files it loaded, and how a run it names no killer of ended', function () use ($mutant, $plan): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 12 => [0], 13 => [0]], []);
    $order = OrderDigest::of(TestId::of('P\Tests\FirstSpec::__pest_evaluable_it_passes'), TestId::of(INTERPRETED_TESTS[0]))->value();
    $ended = Ended::unprinted(255, signalled: false);
    PestRun::write($results, [
        $plan($root, 'n1', 'src/Money.php:11', 'ab'),
        $plan($root, 'n2', 'src/Money.php:12', 'cd'),
        $plan($root, 'n3', 'src/Money.php:13', 'ef'),
        PestRun::made(3),
        PestRun::narrowed('n1', [sprintf('%s/tests/MoneySpec.php', $root), sprintf('%s/tests/FirstSpec.php', $root)]),
        PestRun::killedAt('n1', INTERPRETED_TESTS[0], Placed::at(2, $order, 7)),
        PestRun::ended('n1', Ended::of(1, signalled: false, printed: 'FAILED')),
        PestRun::ended('n2', $ended),
        PestRun::killedAt('n3', INTERPRETED_TESTS[0], Placed::at(1, $order, 8)),
        PestRun::finished('n1', PestStatus::Tested, 0.25),
        PestRun::finished('n2', PestStatus::Tested, 0.25),
        PestRun::finished('n3', PestStatus::Untested, 0.25),
        PestRun::end(),
    ]);
    $result = new Interpretation($project, Patching::off(), MemoryCap::standard())
        ->of(Ran::finished(succeeded: true, output: '  Mutations: 1 untested, 2 tested'), $results, CoverageFile::at(Recorder::coverageBeside($results)));
    $files = Paths::of(Path::of('tests/MoneySpec.php'), Path::of('tests/FirstSpec.php'));
    $evidence = $result instanceof MutationResult ? $result->evidence() : Evidences::none();

    expect($evidence->of($mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::Killed)->id()))
        ->toEqual(Evidence::none()->withPrefix(Prefix::keyedAt(2, Prefix::keyOf($files, $order))))
        ->and($evidence->of($mutant('n2', 'src/Money.php:12', 'cd', MutantStatus::Killed)->id()))
        ->toEqual(Evidence::none()->withEnded($ended))
        ->and($evidence)->toHaveCount(2);
});

it('gives every mutant whose filter a patched run left out the test files its run loaded with no filter, or every one', function () use ($mutant, $plan): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 12 => [0], 13 => [0]], []);
    PestRun::write($results, [
        $plan($root, 'n1', 'src/Money.php:11', 'ab'),
        $plan($root, 'n2', 'src/Money.php:12', 'cd'),
        $plan($root, 'n3', 'src/Money.php:13', 'ef'),
        PestRun::made(3),
        PestRun::narrowed('n1', [sprintf('%s/tests/MoneySpec.php', $root)]),
        PestRun::unfiltered('n1'),
        PestRun::unfiltered('n2'),
        PestRun::narrowed('n3', [sprintf('%s/tests/MoneySpec.php', $root)]),
        PestRun::finished('n1', PestStatus::Untested, 0.25),
        PestRun::finished('n2', PestStatus::Untested, 0.25),
        PestRun::finished('n3', PestStatus::Untested, 0.25),
        PestRun::end(),
    ]);
    $result = new Interpretation($project, Patching::on(Group::named('canary')), MemoryCap::standard())
        ->of(Ran::finished(succeeded: true, output: '  Mutations: 3 untested'), $results, CoverageFile::at(Recorder::coverageBeside($results)));
    $evidence = $result instanceof MutationResult ? $result->evidence() : Evidences::none();

    expect($evidence->of($mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::Survived)->id()))
        ->toEqual(Evidence::none()->loadingUnfiltered(Paths::of(Path::of('tests/MoneySpec.php'))))
        ->and($evidence->of($mutant('n2', 'src/Money.php:12', 'cd', MutantStatus::Survived)->id()))
        ->toEqual(Evidence::none()->loadingUnfiltered(WholeSuite::tests()))
        ->and($evidence)->toHaveCount(2);
});

it('cannot judge a run without the opening run\'s map', function () use ($six, $read): void {
    [$project, $results, $root] = interpretedRun([], []);
    PestRun::write($results, $six($root));
    unlink(sprintf('%s.coverage.php', $results));

    $ran = Ran::finished(succeeded: true, output: INTERPRETED_SUMMARY);

    expect($read($project, $ran, $results))->toEqual(CannotJudge::because(
        sprintf('There is no coverage map at %s.coverage.php, so no test runs any line.', $results),
    ));
});

it('cannot judge a filter too long for Pest unpatched', function () use ($mutant, $plan): void {
    [$project, $results, $root] = interpretedRun([11 => [2, 1]], []);
    PestRun::write($results, [
        $plan($root, 'n1', 'src/Money.php:11', 'ab'),
        PestRun::made(1),
        PestRun::finished('n1', PestStatus::Tested, 0.25),
        PestRun::end(),
    ]);
    $ran = Ran::finished(succeeded: true, output: 'Mutations: 1 tested');
    $patched = new Interpretation($project, Patching::on(Group::named('mutation-canary')), MemoryCap::standard());

    expect(new Interpretation($project, Patching::off(), MemoryCap::standard())->of($ran, $results, CoverageFile::at(Recorder::coverageBeside($results))))->toEqual(CannotJudge::because(
        'Pest cannot pass the filter of the 2 tests covering src/Money.php:11. Turn on pest.patch.',
    ))->and($patched->of($ran, $results, CoverageFile::at(Recorder::coverageBeside($results))))->toEqual(MutationResult::of(Mutants::of(
        $mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::Killed, 0.25),
    ), 0));
});

it('leaves a mutant it made before unjudged, keeping all but its status', function () use ($mutant): void {
    $killed = $mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::Killed, 0.25);

    expect(Interpretation::unjudged($killed, Reason::that('Gone.')))->toEqual(
        $mutant('n1', 'src/Money.php:11', 'ab', MutantStatus::Unjudged, 0.25)->because(Reason::that('Gone.')),
    );
});

it('gives a bridged mutant its mutator\'s own name, family and hint', function () use ($read): void {
    [$project, $results, $root] = interpretedRun([11 => [0]], []);
    PestRun::write($results, [
        PestRun::planned('n1', sprintf('%s/src/Money.php', $root), 11, 'acme/RemoveEcho', 'echo $a;', ''),
        PestRun::made(1),
        PestRun::finished('n1', PestStatus::Untested, 0.5),
        PestRun::end(),
    ]);
    $ran = Ran::finished(succeeded: true, output: "\n  Mutations: 1 untested\n");
    $bridged = new Interpretation($project, Patching::off(), MemoryCap::standard(), Bridges::to(Enabled::of(MutatorSet::of(RemoveEcho::class))))
        ->of($ran, $results, CoverageFile::at(Recorder::coverageBeside($results)));
    $unbridged = $read($project, $ran, $results);

    expect($bridged instanceof MutationResult ? [...$bridged->mutants()][0]->mutation()->family() : $bridged)
        ->toBe(MutatorFamily::RemovedCall)
        ->and($bridged instanceof MutationResult ? [...$bridged->mutants()][0]->mutation()->mutator() : $bridged)
        ->toBe('acme/RemoveEcho')
        ->and($bridged instanceof MutationResult ? [...$bridged->mutants()][0]->mutation()->hint() : $bridged)
        ->toBe('Add a test that checks what is printed.')
        ->and($unbridged instanceof MutationResult ? [...$unbridged->mutants()][0]->mutation()->family() : $unbridged)
        ->toBe(MutatorFamily::Unknown);
});

it('notes how many mutants its split streams left for runs of their own, summed by cause in the order the run wrote them', function () use ($six, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 21 => [], 40 => [0]], [11 => [1]]);
    $records = $six($root);
    $end = array_pop($records);
    PestRun::write($results, [
        ...$records,
        rtrim(RecordLine::counts(StreamCounts::none()->withOwnRuns('forked-nothing', 2)->withOwnRuns('lost', 1))),
        rtrim(RecordLine::counts(StreamCounts::none()->withOwnRuns('forked-nothing', 1)->withOwnRuns('elsewhere', 4))),
        $end,
    ]);
    $result = $read($project, Ran::finished(succeeded: true, output: INTERPRETED_SUMMARY), $results);

    expect($result instanceof MutationResult ? $result->warnings() : $result)->toEqual(Warnings::of(Warning::noting(
        'Split streams left 8 mutants for runs of their own: 3 because a covering test forked nothing; '
        . '1 because a child ended without writing how it came out; 4 because elsewhere.',
    )));
});

it('warns how many forks of its split streams read their state, and how many found it alike, where the run counted them', function () use ($six, $read): void {
    [$project, $results, $root] = interpretedRun([11 => [0], 21 => [], 40 => [0]], [11 => [1]]);
    $records = $six($root);
    $end = array_pop($records);
    PestRun::write($results, [...$records, rtrim(RecordLine::counts(StreamCounts::none()->withForkStates(4, 3))), $end]);
    $result = $read($project, Ran::finished(succeeded: true, output: INTERPRETED_SUMMARY), $results);

    expect($result instanceof MutationResult ? $result->warnings() : $result)->toEqual(Warnings::of(Warning::that(
        "Split streams read the state 4 forks left in parent and child;\n3 of them found it alike, so the fork changed nothing the call returned or held (outbreak.forkStates).",
    )));
});
