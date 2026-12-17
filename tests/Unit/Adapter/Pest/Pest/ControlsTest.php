<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Filesystem\PackageDirectory;
use NightWorksIO\MutationGate\Adapter\Pest\Command;
use NightWorksIO\MutationGate\Adapter\Pest\Controls;
use NightWorksIO\MutationGate\Adapter\Pest\GateVariable;
use NightWorksIO\MutationGate\Adapter\Pest\Invocation;
use NightWorksIO\MutationGate\Adapter\Pest\Patching;
use NightWorksIO\MutationGate\Adapter\Pest\Pest;
use NightWorksIO\MutationGate\Adapter\Pest\PestSteps;
use NightWorksIO\MutationGate\Adapter\Pest\Printed;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\Recorder;
use NightWorksIO\MutationGate\Adapter\Pest\Selection;
use NightWorksIO\MutationGate\Adapter\Runtime\CapDirectory;
use NightWorksIO\MutationGate\Core\Config\Duplicates;
use NightWorksIO\MutationGate\Core\Config\LongFilter;
use NightWorksIO\MutationGate\Core\Config\NarrowedKillTrust;
use NightWorksIO\MutationGate\Core\Config\Toggles;
use NightWorksIO\MutationGate\Core\Config\Triage;
use NightWorksIO\MutationGate\Core\Control\Control;
use NightWorksIO\MutationGate\Core\Control\ControlRun;
use NightWorksIO\MutationGate\Core\Control\ControlRuns;
use NightWorksIO\MutationGate\Core\Control\Controls as UnmutatedControls;
use NightWorksIO\MutationGate\Core\File\Contents;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\Reason;
use NightWorksIO\MutationGate\Core\OwnScript;
use NightWorksIO\MutationGate\Core\Runner\IniScan;
use NightWorksIO\MutationGate\Core\Runner\MutationRequest;
use NightWorksIO\MutationGate\Core\Runner\MutationResult;
use NightWorksIO\MutationGate\Core\Runner\PhpUnitOption;
use NightWorksIO\MutationGate\Core\Runner\Pool;
use NightWorksIO\MutationGate\Core\Runner\ProcessCount;
use NightWorksIO\MutationGate\Core\Runner\Ran;
use NightWorksIO\MutationGate\Core\Runner\RunnerPace;
use NightWorksIO\MutationGate\Core\Runner\RunTests;
use NightWorksIO\MutationGate\Core\Runner\Withheld;
use NightWorksIO\MutationGate\Core\Runner\Workers;
use NightWorksIO\MutationGate\Core\Test\Group;
use NightWorksIO\MutationGate\Core\Test\TestFiles;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Test\WholeSuite;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Tests\Support\PestCases;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\ShellFake;

afterEach(function (): void {
    Scratch::sweep();
});

it('leaves out a kill whose named killer fails as well with the file unmutated, served through Pest\'s override as the mutant was, naming the tests that fail', function (): void {
    $at = PestCases::project();
    $shell = PestCases::overrideSensitive($at, sensitive: true);

    $result = new Pest($at, $shell, PestCases::canary(), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds())->mutate(PestCases::money());
    $mutants = $result instanceof MutationResult ? [...$result->mutants()] : [];

    expect(PestCases::statuses($result))->toBe([MutantStatus::FailsUnmutated])
        ->and($mutants[0]->reason())->toEqual(Reason::that(Controls::FAILS_UNMUTATED))
        ->and($mutants[0]->killers())->toEqual(TestIds::of(TestId::of(PestCases::RUN_ADDS)))
        ->and(PestCases::controls($shell))->toHaveCount(2);
});

it('leaves out a kill no test is named for, confirmed again so, whose control fails with the file unmutated', function (): void {
    $at = PestCases::project();
    $shell = PestCases::overrideSensitive($at, sensitive: true, named: false);

    $result = new Pest($at, $shell, PestCases::canary(), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds())->mutate(PestCases::money());

    expect(PestCases::statuses($result))->toBe([MutantStatus::FailsUnmutated])
        ->and(PestCases::controls($shell))->toHaveCount(1);
});

it('counts a kill confirmed again whose control passes with the file unmutated, served through Pest\'s override', function (bool $named): void {
    $at = PestCases::project();
    $shell = PestCases::overrideSensitive($at, sensitive: false, named: $named);

    $result = new Pest($at, $shell, PestCases::canary(), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds())->mutate(PestCases::money());

    expect(PestCases::statuses($result))->toBe([MutantStatus::Killed]);
})->with([
    'named' => [true],
    'unnamed' => [false],
]);

it('runs each control with the file the mutant changes served unmutated, the narrowed files\' tests as the run judged them, then the covering tests as Pest\'s filter selects them from every test file', function (): void {
    $at = PestCases::project();
    $shell = PestCases::overrideSensitive($at, sensitive: true);

    new Pest($at, $shell, PestCases::canary(), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds())->mutate(PestCases::money());
    [$baseline, $confirmation] = PestCases::controls($shell);
    $printed = Printed::of(Contents::of((string) file_get_contents(sprintf('%s/src/Money.php', $at->root()))), Path::of('src/Money.php'));
    $unmutated = sprintf('%s/.mutation-gate/pest/originals/%s.php', $at->root(), hash('xxh3', $printed instanceof Contents ? $printed->text() : ''));
    $served = [Recorder::MUTANT => sprintf('%s/src/Money.php', $at->root()), Recorder::MUTATED => $unmutated];
    $judging = Invocation::of($at);
    $log = sprintf('%s/.mutation-gate/pest/alone/junit-0.xml', $at->root());

    $grace = Seconds::of(RunnerPace::DEADLINE_GRACE);

    expect($baseline)->toEqual($judging->judging(Paths::of(Path::of(PestCases::spec($at))), WholeSuite::tests(), Withheld::standard(), sprintf('--log-junit=%s', $log))->haltedPast($grace)->with([...$served, ...PestCases::driversOffBeside($at)]))
        ->and($confirmation)->toEqual(
            $judging->judging(Paths::none(), Selection::of(TestIds::of(TestId::of(PestCases::RUN_ADDS)))->filter(), Withheld::standard(), sprintf('--log-junit=%s', $log))->haltedPast($grace)->with([...$served, ...PestCases::driversOffBeside($at)]),
        )
        ->and(file_get_contents($unmutated))->toBe($printed instanceof Contents ? $printed->text() : null);
});

it('runs a held unit\'s narrowed kill\'s control by the group that holds it, as its run was judged', function (): void {
    $at = PestCases::project();
    $shell = PestCases::overrideSensitive($at, sensitive: false);

    new Pest($at, $shell, PestCases::canary(), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds())
        ->mutate(MutationRequest::of(Paths::of(Path::of('src/Money.php')), Group::named('holds:src/Money.php')));

    expect(PestCases::controls($shell)[0]->arguments())->toContain('holds:src/Money.php');
});

it('vouches for a narrowed kill whose order is known by replaying its run unmutated, and leaves it unjudged where the replay took another order', function (bool $sameOrder, MutantStatus $status): void {
    $at = PestCases::project();
    $shell = PestCases::replayed($at, $sameOrder);

    $result = new Pest($at, $shell, PestCases::canary(), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds())->mutate(PestCases::money());
    $replays = array_filter(
        $shell->commands(),
        static fn(Command $command): bool => ($command->environment()[GateVariable::StopAfter->value] ?? false) !== false,
    );

    expect(PestCases::statuses($result))->toBe([$status])
        ->and($replays)->toHaveCount(1)
        ->and(PestCases::controls($shell))->toBe([]);
})->with([
    'the same order' => [true, MutantStatus::Killed],
    'another order' => [false, MutantStatus::Unjudged],
]);

it('runs each run of the tail through the client of a warm worker where runner.workers forks the tail, and fresh otherwise', function (string $runs, Workers $workers, bool $forked): void {
    $at = PestCases::project();
    $shell = match ($runs) {
        'baselines' => PestCases::narrowedKills($at, PestCases::spec($at)),
        'confirmation' => PestCases::overrideSensitive($at, sensitive: false),
        default => PestCases::replayed($at, sameOrder: true),
    };

    new Pest($at, $shell, PestCases::canary(), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds())
        ->mutate(PestCases::money()->across(Pool::of(ProcessCount::single(), $workers)));
    $client = OwnScript::PestClient->started()[0];
    $tail = array_filter($shell->commands(), static fn(Command $command): bool => ! in_array('--mutate', $command->arguments(), strict: true));

    expect($tail)->not->toBe([])
        ->and(array_values(array_unique(array_map(
            static fn(Command $command): bool => in_array($client, $command->arguments(), strict: true),
            $tail,
        ))))->toBe([$forked]);
})->with([
    'baselines, forked' => ['baselines', Workers::Fork, true],
    'baselines, fresh' => ['baselines', Workers::Mutants, false],
    'confirmation\'s controls, forked' => ['confirmation', Workers::Fork, true],
    'replays, forked' => ['replays', Workers::Fork, true],
]);

it('runs each control with its file served unmutated through Pest\'s override', function (): void {
    $at = PestCases::project();
    $shell = ShellFake::answering(Ran::finished(succeeded: true, output: '')->took(Seconds::of(0.4)));
    $control = Control::of(Path::of('src/Money.php'), TestIds::of(TestId::of('P\Tests\MoneySpec::__pest_evaluable_it_adds')), Seconds::of(5.0));
    $runs = new Pest($at, $shell, Patching::off(), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds())->controls(PestCases::money(), UnmutatedControls::of($control));

    expect($runs instanceof ControlRuns ? $runs->of($control) : $runs)->toEqual(ControlRun::ofProcess(Ran::finished(succeeded: true, output: '')->took(Seconds::of(0.4)), TestIds::none()));
});

it('starts each control, and each control started beside the survivors\' runs again, with pcov off as a mutation run sets it, and with it where the run keeps it', function (bool $pcovOff): void {
    $at = PestCases::project();
    $shell = ShellFake::answering(Ran::finished(succeeded: true, output: '')->took(Seconds::of(0.4)));
    $pest = new Pest($at, $shell, PestCases::drivenBy(pcovOff: $pcovOff, xdebugOff: false), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds());
    $control = Control::of(Path::of('src/Money.php'), TestIds::of(TestId::of('P\Tests\MoneySpec::__pest_evaluable_it_adds')), Seconds::of(5.0));

    $pest->controls(PestCases::money(), UnmutatedControls::of($control));
    $pest->controlsStarted(PestCases::money(), UnmutatedControls::of($control))->taken();
    $scanned = array_map(
        static fn(Command $command): bool => str_contains((string) ($command->environment()[IniScan::VARIABLE] ?? ''), sprintf('%s/pcov-off', $at->workspace())),
        $shell->commands(),
    );

    expect($scanned)->toBe([$pcovOff, $pcovOff]);
})->with(['pcov off' => [true], 'pcov kept' => [false]]);

it('runs each control through the client of a warm worker where runner.workers forks the tail under pest.patch', function (Workers $workers, bool $forked): void {
    $at = PestCases::project();
    $shell = ShellFake::answering(Ran::finished(succeeded: true, output: '')->took(Seconds::of(0.4)));
    $control = Control::of(Path::of('src/Money.php'), TestIds::of(TestId::of('P\Tests\MoneySpec::__pest_evaluable_it_adds')), Seconds::of(5.0));
    new Pest($at, $shell, PestCases::canary(), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds())
        ->controls(PestCases::money()->across(Pool::of(ProcessCount::single(), $workers)), UnmutatedControls::of($control));

    expect(in_array(OwnScript::PestClient->started()[0], $shell->commands()[0]->arguments(), strict: true))->toBe($forked);
})->with([
    'fork' => [Workers::Fork, true],
    'mutants' => [Workers::Mutants, false],
]);

it('names a control\'s tests in a file, where Pest\'s filter cannot hold them, only where a patched run sets them as pest.longFilter says, run now or started', function (Patching $patching, bool $started, bool $named): void {
    $shell = ShellFake::answering(Ran::finished(succeeded: true, output: '')->took(Seconds::of(0.4)));
    $pest = new Pest(PestCases::project(), $shell, $patching, new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds());
    $many = array_map(static fn(int $test): TestId => TestId::of(sprintf('P\Tests\MoneySpec::__pest_evaluable_it_adds_case_%04d_of_a_long_data_set', $test)), range(1, 2000));
    $controls = UnmutatedControls::of(Control::of(Path::of('src/Money.php'), TestIds::of(...$many), Seconds::of(5.0)));

    $started ? $pest->controlsStarted(PestCases::money(), $controls)->taken() : $pest->controls(PestCases::money(), $controls);
    $option = sprintf('%s=', PhpUnitOption::TestIdFilterFile->value);
    $files = array_filter($shell->commands()[0]->arguments(), static fn(string $argument): bool => str_starts_with($argument, $option));

    expect($files !== [])->toBe($named);
})->with([
    'set, run now' => [fn(): Patching => PestCases::canary()->stepping(PestSteps::of(Toggles::none(), NarrowedKillTrust::Vouch, LongFilter::Set, Duplicates::JudgeOnce)), false, true],
    'set, started' => [fn(): Patching => PestCases::canary()->stepping(PestSteps::of(Toggles::none(), NarrowedKillTrust::Vouch, LongFilter::Set, Duplicates::JudgeOnce)), true, true],
    'files, run now' => [fn(): Patching => PestCases::canary()->stepping(PestSteps::of(Toggles::none(), NarrowedKillTrust::Vouch, LongFilter::Files, Duplicates::JudgeOnce)), false, false],
    'files, started' => [fn(): Patching => PestCases::canary()->stepping(PestSteps::of(Toggles::none(), NarrowedKillTrust::Vouch, LongFilter::Files, Duplicates::JudgeOnce)), true, false],
    'unpatched, started' => [fn(): Patching => Patching::off()->stepping(PestSteps::of(Toggles::none(), NarrowedKillTrust::Vouch, LongFilter::Set, Duplicates::JudgeOnce)), true, false],
]);

it('starts the unmutated controls of a run beside its survivors\' runs again, and reads what they found once taken', function (): void {
    $shell = ShellFake::answering(Ran::finished(succeeded: true, output: '')->took(Seconds::of(1.5)));
    $pest = new Pest(PestCases::project(), $shell, Patching::off(), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds());
    $control = Control::of(Path::of('src/Money.php'), TestIds::of(TestId::of('P\Tests\MoneySpec::__pest_evaluable_it_adds')), Seconds::of(5.0));

    $runs = $pest->controlsStarted(MutationRequest::of(Paths::of(Path::of('src/Money.php')), WholeSuite::tests()), UnmutatedControls::of($control))->taken();

    expect($runs instanceof ControlRuns ? $runs->of($control) : $runs)->toEqual(ControlRun::ofProcess(Ran::finished(succeeded: true, output: '')->took(Seconds::of(1.5)), TestIds::none()))
        ->and($shell->handled())->toBe([[true, false]]);
});

it('loads only the files a control\'s tests are in where the request places each of them, every test file where one has no place, and its run\'s own files where it selects by them', function (): void {
    $at = PestCases::project();
    $adds = TestId::of('P\Tests\MoneySpec::__pest_evaluable_it_adds');
    $books = TestId::of('P\Tests\LedgerSpec::__pest_evaluable_it_books');
    $money = PestCases::money();
    $placed = $money->narrowedTo($money->files(), $money->narrowing()->placing(
        TestFiles::none()->placing(Path::of('tests/MoneySpec.php'), TestIds::of($adds)),
    ));
    $named = static function (MutationRequest $request, TestId ...$tests) use ($at): array {
        $shell = ShellFake::answering(Ran::finished(succeeded: true, output: '')->took(Seconds::of(0.4)));
        $control = Control::of(Path::of('src/Money.php'), TestIds::of(...$tests), Seconds::of(5.0));
        new Pest($at, $shell, Patching::off(), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds())
            ->controls($request, UnmutatedControls::of($control));

        return array_values(array_filter(
            $shell->commands()[0]->arguments(),
            static fn(string $argument): bool => str_ends_with($argument, 'Spec.php'),
        ));
    };

    $shell = ShellFake::answering(Ran::finished(succeeded: true, output: '')->took(Seconds::of(0.4)));
    $byItsFiles = Control::running(
        Path::of('src/Money.php'),
        RunTests::loading(TestIds::of($adds), Paths::of(Path::of('tests/LedgerSpec.php'))),
        Seconds::of(5.0),
    );
    new Pest($at, $shell, Patching::off(), new CapDirectory(), new PackageDirectory(), Triage::standard()->limits()->bounds())
        ->controls($placed, UnmutatedControls::of($byItsFiles));

    expect($named($placed, $adds))->toBe(['tests/MoneySpec.php'])
        ->and($named($placed, $adds, $books))->toBe([])
        ->and($named($money, $adds))->toBe([])
        ->and(array_values(array_filter($shell->commands()[0]->arguments(), static fn(string $argument): bool => str_ends_with($argument, 'Spec.php'))))
        ->toBe(['tests/LedgerSpec.php']);
});
