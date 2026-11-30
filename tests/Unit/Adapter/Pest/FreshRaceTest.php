<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Native\Placement;
use NightWorksIO\MutationGate\Adapter\Pest\Command;
use NightWorksIO\MutationGate\Adapter\Pest\FreshRace;
use NightWorksIO\MutationGate\Adapter\Pest\FreshRun;
use NightWorksIO\MutationGate\Adapter\Pest\FreshRuns;
use NightWorksIO\MutationGate\Adapter\Pest\HandedOver;
use NightWorksIO\MutationGate\Adapter\Pest\Patching;
use NightWorksIO\MutationGate\Adapter\Pest\PestSteps;
use NightWorksIO\MutationGate\Adapter\Pest\Project;
use NightWorksIO\MutationGate\Adapter\Runtime\CapDirectory;
use NightWorksIO\MutationGate\Core\Config\Duplicates;
use NightWorksIO\MutationGate\Core\Config\LongFilter;
use NightWorksIO\MutationGate\Core\Config\NarrowedKillTrust;
use NightWorksIO\MutationGate\Core\Config\Preloaded;
use NightWorksIO\MutationGate\Core\Config\Toggle;
use NightWorksIO\MutationGate\Core\Config\Toggles;
use NightWorksIO\MutationGate\Core\Cost\Laps;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Mutant\Location;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\Mutation;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\Reason;
use NightWorksIO\MutationGate\Core\Native\Guard;
use NightWorksIO\MutationGate\Core\Native\PlacedMutant;
use NightWorksIO\MutationGate\Core\Native\Variable;
use NightWorksIO\MutationGate\Core\Runner\LimitBounds;
use NightWorksIO\MutationGate\Core\Runner\MemoryCap;
use NightWorksIO\MutationGate\Core\Runner\MutationRequest;
use NightWorksIO\MutationGate\Core\Runner\MutationResult;
use NightWorksIO\MutationGate\Core\Runner\PhpUnitOption;
use NightWorksIO\MutationGate\Core\Runner\Pool;
use NightWorksIO\MutationGate\Core\Runner\ProcessCount;
use NightWorksIO\MutationGate\Core\Runner\Ran;
use NightWorksIO\MutationGate\Core\Runner\Workers;
use NightWorksIO\MutationGate\Core\Test\Group;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Test\WholeSuite;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Time\Unlimited;
use NightWorksIO\MutationGate\Core\Time\Unmeasured;
use NightWorksIO\MutationGate\Tests\Support\JUnitLogs;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\ShellFake;

afterEach(function (): void {
    Scratch::sweep();
});

/** The mutant of `src/Money.php` that subtracts, left unjudged as preloaded. */
function freshRaceMutant(): Mutant
{
    $diff = "--- Original\n+++ New\n@@ @@\n {\n-    return 1 + 1;\n+    return 1 - 1;\n }";

    return Mutant::of(
        MutantId::hash(Path::of('src/Money.php'), 'PlusToMinus', $diff, 0),
        'PlusToMinus',
        Location::of(Path::of('src/Money.php'), Line::of(2), Line::of(2)),
        Mutation::of('PlusToMinus', MutatorFamily::Arithmetic, $diff),
        MutantStatus::Unjudged,
        Unmeasured::duration(),
    )->because(Reason::preloaded(Path::of('src/Money.php')));
}

/** The test of `tests/MoneySpec.php` named so, which covers the second line of `src/Money.php`. */
function freshRaceTest(string $name): TestId
{
    return TestId::of(sprintf('P\Tests\MoneySpec::__pest_evaluable_it_%s', $name));
}

/**
 * A shell whose runs end by what each is: the fresh run itself (`run`), which takes long, the part of its tests raced
 * beside it that holds `it adds` (`adds`) or `it subtracts` (`subtracts`), which are quick, or a part's unmutated run
 * (`control`). Each of the first three fails the test this names for it, or passes where it names none; the control
 * passes as said. The fresh run ends otherwise where this says how (see freshRaceEnd()).
 *
 * @param array<string, string> $failing the test each fails, by what it is
 */
function freshRaceShell(array $failing, bool $controlPasses, string $runEnds = ''): ShellFake
{
    return new ShellFake(static function (Command $command) use ($failing, $controlPasses, $runEnds): Ran {
        $kind = freshRaceKind($command);
        $guard = (string) ($command->environment()[Variable::Guard->value] ?? '');
        $ran = match (true) {
            $kind === 'control' => Ran::finished(succeeded: $controlPasses, output: ''),
            $kind === 'run' && $runEnds !== '' => freshRaceEnd($runEnds, $guard),
            default => freshRaceTests($command, $guard, $failing[$kind] ?? ''),
        };

        return $ran->took(Seconds::of($kind === 'run' ? 100.0 : 1.0));
    });
}

/** What a command of the race is: the fresh run, a part by the test it holds, or a part's unmutated run. */
function freshRaceKind(Command $command): string
{
    $environment = $command->environment();
    $guard = (string) ($environment[Variable::Guard->value] ?? '');
    $mutated = (string) ($environment[Variable::Mutated->value] ?? '');

    return match (true) {
        str_ends_with($mutated, 'unmutated.php') => 'control',
        str_contains($guard, '/race-0/') => 'adds',
        str_contains($guard, '/race-1/') => 'subtracts',
        default => 'run',
    };
}

/** A run that serves the mutant and fails the test of this name, or passes where it names none. */
function freshRaceTests(Command $command, string $guard, string $fails): Ran
{
    file_put_contents($guard, sprintf("%s\n", Guard::SERVED));

    if ($fails === '') {
        JUnitLogs::passing($command->arguments(), 'it adds', 'tests/MoneySpec.php::it adds');

        return Ran::finished(succeeded: true, output: '');
    }

    JUnitLogs::failing($command->arguments(), sprintf('it %s', $fails), sprintf('tests/MoneySpec.php::it %s', $fails));

    return Ran::finished(succeeded: false, output: 'FAILED');
}

/**
 * A fresh run that ends other than by its tests: stopped at its limit with the mutant served (`stopped`), failed on
 * exactly the memory cap (`memory`), or ended before it served the mutant (`unserved`).
 */
function freshRaceEnd(string $ends, string $guard): Ran
{
    if ($ends !== 'unserved') {
        file_put_contents($guard, sprintf("%s\n", Guard::SERVED));
    }

    return match ($ends) {
        'stopped' => Ran::stopped(''),
        'memory' => Ran::finished(
            succeeded: false,
            output: sprintf('Allowed memory size of %d bytes exhausted', MemoryCap::standard()->bytes()),
        ),
        default => Ran::finished(succeeded: true, output: ''),
    };
}

/**
 * The mutant judged again in a pool of three places through this shell, under `pest.freshRace` as given, with the
 * commands the shell was given.
 *
 * @return array{Mutant, list<Command>}
 */
function freshRaceJudged(ShellFake $shell, bool $racing): array
{
    $root = (string) realpath(Scratch::directory());
    Scratch::write($root, 'src/Money.php', "<?php\nfunction add(){return 1+1;}\n");
    $at = Project::at($root, Paths::none(), Path::of('.gate'), Path::of('vendor'));
    $map = CoverageMap::of()
        ->covered(Path::of('src/Money.php'), Line::of(2), freshRaceTest('adds'), freshRaceTest('subtracts'))
        ->timed(freshRaceTest('adds'), Seconds::of(0.1))
        ->timed(freshRaceTest('subtracts'), Seconds::of(50.0));
    $placement = Placement::inPestRunner($at->root(), Paths::none(), Path::of('vendor'), Path::of('.gate'));
    $patching = Patching::on(Group::named('canary'))->stepping(PestSteps::of(
        Toggles::of(Toggle::PestFreshRace, $racing),
        NarrowedKillTrust::Vouch,
        LongFilter::Files,
        Duplicates::JudgeOnce,
        preloaded: Preloaded::Fresh,
    ));
    $judged = new FreshRuns($at, $placement, $shell, new CapDirectory(), $patching, LimitBounds::between(Seconds::of(10.0), Seconds::of(300.0)))
        ->judged(
            MutationResult::skippingNone(Mutants::of(freshRaceMutant())),
            MutationRequest::of(Paths::of(Path::of('src/Money.php')), WholeSuite::tests())
                ->across(Pool::of(ProcessCount::of(3), Workers::Fresh))
                ->cappedAt(MemoryCap::standard()),
            new HandedOver($map, $at),
            static fn(): Unlimited => Unlimited::time(),
            Laps::since(static fn(): Seconds => Seconds::of(0.0), Seconds::of(0.0)),
        );

    return [[...$judged->mutants()][0], $shell->commands()];
}

it('settles a mutant by the part raced beside its fresh run that kills it first, once that part passes unmutated', function (): void {
    [$mutant, $commands] = freshRaceJudged(freshRaceShell(['run' => 'subtracts', 'adds' => 'adds'], controlPasses: true), racing: true);

    expect([$mutant->status(), [...$mutant->killers()]])->toEqual([MutantStatus::Killed, [freshRaceTest('adds')]])
        ->and((string) ($commands[0]->environment()[MemoryCap::SCAN_DIR] ?? ''))->toContain('/.gate/pest/fresh/')
        ->and($commands)->toHaveCount(4);
});

it('runs the fresh run again in full where the winning part fails unmutated, and judges by that run', function (): void {
    [$mutant, $commands] = freshRaceJudged(freshRaceShell(['run' => 'subtracts', 'adds' => 'adds'], controlPasses: false), racing: true);

    expect([$mutant->status(), [...$mutant->killers()]])->toEqual([MutantStatus::Killed, [freshRaceTest('subtracts')]])
        ->and($commands)->toHaveCount(5);
});

it('judges every mutant as its fresh run alone does, raced or not, where no part kills it', function (string $runFails, string $runEnds, MutantStatus $status): void {
    $failing = $runFails === '' ? [] : ['run' => $runFails];
    [$raced, $racedCommands] = freshRaceJudged(freshRaceShell($failing, controlPasses: true, runEnds: $runEnds), racing: true);
    Scratch::sweep();
    [$alone, $aloneCommands] = freshRaceJudged(freshRaceShell($failing, controlPasses: true, runEnds: $runEnds), racing: false);

    expect($raced->status())->toBe($status)
        ->and($alone->status())->toBe($status)
        ->and([count($racedCommands), count($aloneCommands)])->toBe([3, 1]);
})->with([
    'every test passes' => ['', '', MutantStatus::Survived],
    'only the run kills, by a test no part fails' => ['adds', '', MutantStatus::Killed],
    'the run stops at its limit with the mutant served' => ['', 'stopped', MutantStatus::TimedOut],
    'the run fails on exactly the memory cap' => ['', 'memory', MutantStatus::OutOfMemory],
    'the run ends before it serves the mutant' => ['', 'unserved', MutantStatus::Unjudged],
]);

it('judges killed by a part whose unmutated run passes a mutant its fresh run alone judges otherwise, the four approved differences', function (string $runEnds, MutantStatus $alone): void {
    $shell = static fn(): ShellFake => freshRaceShell(['adds' => 'adds'], controlPasses: true, runEnds: $runEnds);
    [$raced] = freshRaceJudged($shell(), racing: true);
    Scratch::sweep();
    [$unraced] = freshRaceJudged($shell(), racing: false);

    expect([$raced->status(), [...$raced->killers()]])->toEqual([MutantStatus::Killed, [freshRaceTest('adds')]])
        ->and($unraced->status())->toBe($alone);
})->with([
    'the run alone stops at its limit first' => ['stopped', MutantStatus::TimedOut],
    'the run alone fails on exactly the memory cap first' => ['memory', MutantStatus::OutOfMemory],
    'the run alone ends without serving the mutant' => ['unserved', MutantStatus::Unjudged],
    'the run alone passes, an earlier test hiding the mutant from the killing one' => ['', MutantStatus::Survived],
]);

/**
 * A run of the mutant named so, its command and its unmutated run told apart by the name, whose wrapper served the
 * mutant, covered by `it adds`; ended as {@see freshRaceKill()} or {@see freshRacePass()} say.
 */
function freshRaceRun(string $name): FreshRun
{
    $files = new class implements PlacedMutant {
        public function guard(): string
        {
            return 'guard';
        }

        public function guarded(): Guard
        {
            return Guard::of([Guard::SERVED]);
        }

        public function original(): string
        {
            return 'src/Money.php';
        }

        public function mutated(): string
        {
            return 'mutated.php';
        }
    };
    $log = sprintf('%s/%s.xml', Scratch::directory(), $name);

    return FreshRun::of(
        freshRaceMutant(),
        TestIds::of(freshRaceTest('adds')),
        $files,
        Command::of('run', $name, sprintf('%s=%s', PhpUnitOption::LogJunit->value, $log)),
        Command::of('control', $name),
        $log,
        Seconds::of(10.0),
        filtered: true,
    );
}

/** How a run ended that failed its covering test, so that it kills its mutant by that test's name. */
function freshRaceKill(FreshRun $run): Ran
{
    JUnitLogs::failing($run->command()->arguments(), 'it adds', 'tests/MoneySpec.php::it adds');

    return Ran::finished(succeeded: false, output: 'FAILED');
}

/** How a run ended that passed its covering test, so that its mutant survives it. */
function freshRacePass(FreshRun $run): Ran
{
    JUnitLogs::passing($run->command()->arguments(), 'it adds', 'tests/MoneySpec.php::it adds');

    return Ran::finished(succeeded: true, output: '');
}

/**
 * A race of three runs, the first beside two parts and the second beside one: the runs at 0 to 2, then the parts
 * at 3 and 4 (of the first run) and 5 (of the second).
 *
 * @return array{FreshRace, list<FreshRun>, list<FreshRun>}
 */
function freshRaceOfThree(): array
{
    $runs = [freshRaceRun('run-0'), freshRaceRun('run-1'), freshRaceRun('run-2')];
    $parts = [freshRaceRun('part-a'), freshRaceRun('part-b'), freshRaceRun('part-c')];

    return [FreshRace::of($runs, [[$parts[0], $parts[1]], [$parts[2]]], MemoryCap::standard()), $runs, $parts];
}

it('runs every run in its position and then every part, each run\'s parts together', function (): void {
    [$race, $runs, $parts] = freshRaceOfThree();

    expect($race->commands())->toEqual(FreshRace::commandsOf([...$runs, ...$parts]))
        ->and($race->commands()[3])->toEqual(Command::of('run', 'part-a', $parts[0]->command()->arguments()[2]));
});

it('lets go the other parts of a run and the run itself once a part kills it, the first part to kill winning', function (): void {
    [$race, , $parts] = freshRaceOfThree();
    $first = freshRaceKill($parts[0]);

    expect($race->settled([]))->toBe([])
        ->and($race->controls())->toBe([])
        ->and($race->settled([3 => $first]))->toBe([4, 0])
        ->and($race->settled([3 => $first, 4 => freshRaceKill($parts[1])]))->toBe([0])
        ->and($race->settled([3 => $first, 4 => Ran::stopped(''), 0 => Ran::stopped('')]))->toBe([])
        ->and($race->controls())->toEqual([Command::of('control', 'part-a')]);
});

it('lets go the parts of a run that ended by itself, and gives no part a run that had ended', function (): void {
    [$race, $runs, $parts] = freshRaceOfThree();
    $ended = freshRacePass($runs[1]);

    expect($race->settled([1 => $ended]))->toBe([5])
        ->and($race->settled([1 => $ended, 5 => freshRaceKill($parts[2])]))->toBe([])
        ->and($race->controls())->toBe([]);
});

it('gives no run to a part that did not kill its mutant', function (): void {
    [$race, , $parts] = freshRaceOfThree();

    expect($race->settled([5 => freshRacePass($parts[2])]))->toBe([])
        ->and($race->controls())->toBe([]);
});

it('runs again each run whose winning part\'s unmutated run did not pass or never started, and no other', function (): void {
    [$race, , $parts] = freshRaceOfThree();
    $passed = Ran::finished(succeeded: true, output: '');
    $failed = Ran::finished(succeeded: false, output: '');

    expect($race->settled([5 => freshRaceKill($parts[2]), 3 => freshRaceKill($parts[0])]))->toBe([4, 0, 1])
        ->and($race->controls())->toEqual([Command::of('control', 'part-a'), Command::of('control', 'part-c')])
        ->and($race->lost([$passed, $passed]))->toBe([])
        ->and($race->lost([$passed, $failed]))->toBe([1])
        ->and($race->lost([$failed, $passed]))->toBe([0])
        ->and($race->lost([$passed]))->toBe([1])
        ->and($race->lost([]))->toBe([0, 1]);
});

it('settles each run as its winning part, as it ended again, or as it ended itself, and leaves out one whose second run never started', function (): void {
    [$race, $runs, $parts] = freshRaceOfThree();
    $won = [3 => freshRaceKill($parts[0]), 5 => freshRaceKill($parts[2])];
    $alone = freshRacePass($runs[2]);
    $stopped = Ran::stopped('');
    $again = Ran::finished(succeeded: true, output: 'again');
    $race->settled($won);
    $ended = [0 => $stopped, 1 => $stopped, 2 => $alone, 3 => $won[3], 5 => $won[5]];

    expect($race->settledRuns($ended, [], []))->toEqual([[$parts[0], $parts[2], $runs[2]], [0 => $won[3], 1 => $won[5], 2 => $alone]])
        ->and($race->settledRuns($ended, [1], [$again]))->toEqual([[$parts[0], $runs[1], $runs[2]], [0 => $won[3], 1 => $again, 2 => $alone]])
        ->and($race->settledRuns($ended, [1], []))->toEqual([[$parts[0], $runs[1], $runs[2]], [0 => $won[3], 2 => $alone]])
        ->and($race->settledRuns($ended, [0, 1], [$again]))->toEqual([[$runs[0], $runs[1], $runs[2]], [0 => $again, 2 => $alone]]);
});

/** The mutant of the third line of `src/Money.php` that adds, left unjudged as preloaded. */
function freshRaceOther(): Mutant
{
    $diff = "--- Original\n+++ New\n@@ @@\n {\n-    return 2 - 1;\n+    return 2 + 1;\n }";

    return Mutant::of(
        MutantId::hash(Path::of('src/Money.php'), 'MinusToPlus', $diff, 0),
        'MinusToPlus',
        Location::of(Path::of('src/Money.php'), Line::of(3), Line::of(3)),
        Mutation::of('MinusToPlus', MutatorFamily::Arithmetic, $diff),
        MutantStatus::Unjudged,
        Unmeasured::duration(),
    )->because(Reason::preloaded(Path::of('src/Money.php')));
}

/** A map of `src/Money.php`: its second line covered by a quick and a slow test, its third by three quick ones. */
function freshRaceMapOfTwo(): CoverageMap
{
    $map = CoverageMap::of()
        ->covered(Path::of('src/Money.php'), Line::of(2), freshRaceTest('adds'), freshRaceTest('subtracts'))
        ->timed(freshRaceTest('adds'), Seconds::of(0.1))
        ->timed(freshRaceTest('subtracts'), Seconds::of(50.0));

    foreach ([1, 2, 3] as $number) {
        $test = freshRaceTest(sprintf('quick_%d', $number));
        $map = $map->covered(Path::of('src/Money.php'), Line::of(3), $test)->timed($test, Seconds::of(0.1 * $number));
    }

    return $map;
}

/** How many of these commands are a part raced beside this mutant's fresh run, its unmutated runs left out. */
function freshRaceParts(ShellFake $shell, Mutant $mutant): int
{
    return count(array_filter($shell->commands(), static function (Command $command) use ($mutant): bool {
        $guard = (string) ($command->environment()[Variable::Guard->value] ?? '');
        $mutated = (string) ($command->environment()[Variable::Mutated->value] ?? '');

        return str_contains($guard, '/race-')
            && str_contains($guard, $mutant->id()->value())
            && ! str_ends_with($mutated, 'unmutated.php');
    }));
}

/**
 * How many parts raced beside each of these mutants' fresh runs in a pool of this many places, with how many sets
 * of commands the shell started to race. The mutant of the second line has the longer limit.
 *
 * @param  int<1, max>  $places
 * @param  list<Mutant> $judging
 * @return array{list<int>, int}
 */
function freshRaceShares(int $places, array $judging): array
{
    $root = (string) realpath(Scratch::directory());
    Scratch::write($root, 'src/Money.php', "<?php\nfunction add(){return 1+1;}\nfunction sub(){return 2-1;}\n");
    $at = Project::at($root, Paths::none(), Path::of('.gate'), Path::of('vendor'));
    $shell = freshRaceShell([], controlPasses: true);
    $placement = Placement::inPestRunner($at->root(), Paths::none(), Path::of('vendor'), Path::of('.gate'));
    $patching = Patching::on(Group::named('canary'))->stepping(PestSteps::of(
        Toggles::of(Toggle::PestFreshRace, on: true),
        NarrowedKillTrust::Vouch,
        LongFilter::Files,
        Duplicates::JudgeOnce,
        preloaded: Preloaded::Fresh,
    ));
    new FreshRuns($at, $placement, $shell, new CapDirectory(), $patching, LimitBounds::between(Seconds::of(10.0), Seconds::of(300.0)))
        ->judged(
            MutationResult::skippingNone(Mutants::of(...$judging)),
            MutationRequest::of(Paths::of(Path::of('src/Money.php')), WholeSuite::tests())
                ->across(Pool::of(ProcessCount::of($places), Workers::Fresh))
                ->cappedAt(MemoryCap::standard()),
            new HandedOver(freshRaceMapOfTwo(), $at),
            static fn(): Unlimited => Unlimited::time(),
            Laps::since(static fn(): Seconds => Seconds::of(0.0), Seconds::of(0.0)),
        );

    return [
        array_map(static fn(Mutant $mutant): int => freshRaceParts($shell, $mutant), $judging),
        count($shell->handled()),
    ];
}

it('shares the places the fresh runs leave idle among them, the longest-limited first, and races none on a share under two', function (): void {
    $long = freshRaceMutant();
    $short = freshRaceOther();

    expect(freshRaceShares(1, [$long]))->toBe([[0], 0])
        ->and(freshRaceShares(2, [$long]))->toBe([[0], 0])
        ->and(freshRaceShares(3, [$long]))->toBe([[2], 1])
        ->and(freshRaceShares(3, [$long, $short]))->toBe([[0, 0], 0])
        ->and(freshRaceShares(4, [$long, $short]))->toBe([[0, 2], 1])
        ->and(freshRaceShares(4, [$short, $long]))->toBe([[2, 0], 1])
        ->and(freshRaceShares(6, [$long, $short]))->toBe([[2, 2], 1]);
});
