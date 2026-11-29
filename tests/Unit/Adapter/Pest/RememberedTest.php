<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\HandedOver;
use NightWorksIO\MutationGate\Adapter\Pest\Project;
use NightWorksIO\MutationGate\Adapter\Pest\Remembered;
use NightWorksIO\MutationGate\Adapter\Pest\ReplayVerdict;
use NightWorksIO\MutationGate\Adapter\Pest\Unexecutable\Selector;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Control\ControlEnd;
use NightWorksIO\MutationGate\Core\Control\ControlRun;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Runner\ChildVariable;
use NightWorksIO\MutationGate\Core\Runner\Withheld;
use NightWorksIO\MutationGate\Core\Test\Suites;
use NightWorksIO\MutationGate\Core\Test\TestCases;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Test\TestListing;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Tests\Support\ListingStarts;
use NightWorksIO\MutationGate\Tests\Support\ReplayRuns;
use NightWorksIO\MutationGate\Tests\Support\Scratch;

afterEach(function (): void {
    Scratch::sweep();
});

it('learns each thing once, and each listing once for its suites and what it withheld', function (): void {
    $remembered = new Remembered();
    $asked = [];
    $listing = static function (string $name) use (&$asked): Closure {
        return static function () use ($name, &$asked): TestListing {
            $asked[] = $name;

            return TestListing::of(TestIds::of(TestId::of($name)));
        };
    };

    $first = $remembered->listing(Withheld::standard(), Suites::all(), $listing('first'));
    $again = $remembered->listing(Withheld::standard(), Suites::all(), $listing('again'));
    $other = $remembered->listing(Withheld::of('DEPLOY_*'), Suites::all(), $listing('other'));
    $suites = $remembered->listing(Withheld::standard(), Suites::listed('Process'), $listing('suites'));
    $suitesAgain = $remembered->listing(Withheld::standard(), Suites::listed('Process'), $listing('suites again'));
    $patched = [$remembered->patched(static fn(): bool => true), $remembered->patched(static fn(): bool => false)];
    $map = $remembered->map(Path::of('planned'), static fn(): CoverageMap => CoverageMap::of());
    $mapAgain = $remembered->map(Path::of('planned'), static fn(): CannotJudge => CannotJudge::because('read again'));
    $written = 0;
    $remembered->writeOnce('/m', static function () use (&$written): void {
        $written++;
    });
    $remembered->writeOnce('/m', static function () use (&$written): void {
        $written++;
    });

    expect($first)->toBe($again)
        ->and($other)->not->toBe($first)
        ->and($suites)->toBe($suitesAgain)
        ->and($asked)->toBe(['first', 'other', 'suites'])
        ->and($patched)->toBe([true, true])
        ->and($mapAgain)->toBe($map)
        ->and($written)->toBe(1);
});

it('lists together only the sets of suites not yet listed, each once, and answers each in the order asked', function (): void {
    $remembered = new Remembered();
    $starts = new ListingStarts();

    $known = $remembered->listing(Withheld::standard(), Suites::listed('Unit'), static fn(): TestListing => TestListing::none());
    $listed = $remembered->listings(Withheld::standard(), $starts->starting(), Suites::listed('Process'), Suites::listed('Unit'), Suites::listed('Process'))->taken();
    $again = $remembered->listings(Withheld::standard(), $starts->starting(), Suites::listed('Unit'), Suites::listed('Process'))->taken();

    expect($listed[1])->toBe($known)
        ->and($listed[0])->toBe($listed[2])
        ->and($listed[0])->toEqual(TestListing::of(TestIds::of(TestId::of(Suites::listed('Process')->joined()))))
        ->and($again)->toBe([$known, $listed[0]])
        ->and($starts->asked)->toBe([[Suites::listed('Process')->joined()]])
        ->and($starts->stopped)->toBe(0);
});

it('answers a set of suites started and not yet taken with what it lists, and starts it no second time', function (): void {
    $remembered = new Remembered();
    $starts = new ListingStarts();

    $pending = $remembered->listings(Withheld::standard(), $starts->starting(), Suites::listed('Unit'), Suites::listed('Process'));
    $again = $remembered->listings(Withheld::standard(), $starts->starting(), Suites::listed('Process'));
    $alone = $remembered->listing(Withheld::standard(), Suites::listed('Unit'), static fn(): TestListing => TestListing::none());

    expect($alone)->toEqual(TestListing::of(TestIds::of(TestId::of(Suites::listed('Unit')->joined()))))
        ->and($again->taken())->toBe([$pending->taken()[1]])
        ->and($pending->taken()[0])->toBe($alone)
        ->and($starts->asked)->toBe([[Suites::listed('Unit')->joined(), Suites::listed('Process')->joined()]]);
});

it('lists a set of suites anew where the listing it waited on was stopped by those that started it', function (): void {
    $remembered = new Remembered();
    $starts = new ListingStarts();

    $first = $remembered->listings(Withheld::standard(), $starts->starting(), Suites::listed('Unit'));
    $waiting = $remembered->listings(Withheld::standard(), $starts->starting(), Suites::listed('Unit'), Suites::listed('Process'));
    $first->stop();

    expect($waiting->taken())->toEqual([
        TestListing::of(TestIds::of(TestId::of(Suites::listed('Unit')->joined()))),
        TestListing::of(TestIds::of(TestId::of(Suites::listed('Process')->joined()))),
    ])
        ->and($starts->asked)->toBe([
            [Suites::listed('Unit')->joined()],
            [Suites::listed('Process')->joined()],
            [Suites::listed('Unit')->joined()],
        ])
        ->and($starts->stopped)->toBe(1);
});

it('stops the listings it started when stopped, and forgets them, so a set of suites asked after lists anew', function (): void {
    $remembered = new Remembered();
    $starts = new ListingStarts();

    $remembered->listings(Withheld::standard(), $starts->starting(), Suites::listed('Unit'))->stop();
    $alone = $remembered->listing(Withheld::standard(), Suites::listed('Unit'), static fn(): TestListing => TestListing::none());
    $remembered->listings(Withheld::standard(), $starts->starting(), Suites::listed('Unit'))->stop();

    expect($starts->stopped)->toBe(1)
        ->and($alone)->toEqual(TestListing::none())
        ->and($starts->asked)->toBe([[Suites::listed('Unit')->joined()]]);
});

it('runs each baseline once, all it does not know in one call, and keeps nothing of one stopped or never started, which was halted', function (): void {
    $remembered = new Remembered();
    $asked = [];
    $failed = ControlRun::failed(TestIds::of(TestId::of('Tests\MoneyTest::testAdds')));
    $running = static function (ControlRun ...$ends) use (&$asked): Closure {
        return static function (array $keys) use ($ends, &$asked): array {
            $asked[] = $keys;

            return array_values($ends);
        };
    };
    $ends = static function (array $runs): array {
        $ended = [];

        foreach ($runs as $run) {
            $ended[] = $run instanceof ControlRun ? $run->end() : $run;
        }

        return $ended;
    };

    $first = $remembered->baselines(
        ['passes', 'fails', 'passes', 'stopped', 'unstarted'],
        $running(ControlRun::passed(Seconds::of(1.0)), $failed, ControlRun::ranOut()),
    );
    $again = $remembered->baselines(
        ['fails', 'stopped', 'passes', 'unstarted'],
        $running(ControlRun::passed(Seconds::of(1.0)), ControlRun::passed(Seconds::of(1.0))),
    );
    $known = $remembered->baselines(['passes'], $running());

    expect([$ends($first), $ends($again), $ends($known)])->toBe([
        [ControlEnd::Passed, ControlEnd::Failed, ControlEnd::Passed, ControlEnd::RanOut, ControlEnd::Halted],
        [ControlEnd::Failed, ControlEnd::Passed, ControlEnd::Passed, ControlEnd::Passed],
        [ControlEnd::Passed],
    ])
        ->and($first[1])->toBe($failed)
        ->and($again[0])->toBe($failed)
        ->and($asked)->toBe([['passes', 'fails', 'stopped', 'unstarted'], ['stopped', 'unstarted']]);
});

it('replays each key not yet kept once, though it is asked for twice, none where every key is kept, and keeps no replay that had no time', function (): void {
    $remembered = new Remembered();
    $replays = new ReplayRuns(['b']);

    $first = $remembered->replays(['a', 'b', 'a'], $replays->run(...));
    $again = $remembered->replays(['a', 'b'], $replays->run(...));
    $kept = $remembered->replays(['a'], $replays->run(...));

    expect($replays->ran())->toBe([['a', 'b'], ['b']])
        ->and($kept)->toBe([ReplayVerdict::Stands])
        ->and($first)->toBe([ReplayVerdict::Stands, ReplayVerdict::NoTime, ReplayVerdict::Stands])
        ->and($again)->toBe([ReplayVerdict::Stands, ReplayVerdict::NoTime]);
});

it('lists the tests once for each digest of the test files watch sets, and names them once for it, afresh without one', function (): void {
    $remembered = new Remembered();
    $listed = 0;
    $named = 0;
    $listing = static function () use (&$listed): TestListing {
        ++$listed;

        return TestListing::none();
    };
    $naming = static function () use (&$named): CannotJudge {
        ++$named;

        return CannotJudge::because('unnamed');
    };
    $round = static function (string $key) use ($remembered, $listing, $naming): void {
        putenv(sprintf('%s=%s', ChildVariable::TestsKey->value, $key));
        $remembered->listing(Withheld::standard(), Suites::all(), $listing);
        $remembered->names(Withheld::standard(), $naming);
    };

    try {
        $round('');
        $round('');
        $once = [$listed, $named];
        $round('a');
        $round('a');
        $round('b');
    } finally {
        putenv(ChildVariable::TestsKey->value);
    }

    expect($once)->toBe([1, 2])
        ->and([$listed, $named])->toBe([3, 4]);
});

it('answers each ask afresh where pest.remember is off, keeping nothing from an earlier one', function (): void {
    $remembered = new Remembered(remembers: false);
    $patched = [$remembered->patched(static fn(): bool => true), $remembered->patched(static fn(): bool => false)];
    $map = $remembered->map(Path::of('planned'), static fn(): CannotJudge => CannotJudge::because('read first'));
    $mapAgain = $remembered->map(Path::of('planned'), static fn(): CannotJudge => CannotJudge::because('read again'));
    $written = 0;
    $remembered->writeOnce('/m', static function () use (&$written): void {
        $written++;
    });
    $remembered->writeOnce('/m', static function () use (&$written): void {
        $written++;
    });

    expect($patched)->toBe([true, false])
        ->and($map)->toEqual(CannotJudge::because('read first'))
        ->and($mapAgain)->toEqual(CannotJudge::because('read again'))
        ->and($written)->toBe(2);
});

it('lists each set of suites afresh where pest.remember is off, taking a listing started and not yet taken once', function (): void {
    $remembered = new Remembered(remembers: false);
    $starts = new ListingStarts();
    $asked = 0;
    $listing = static function () use (&$asked): TestListing {
        $asked++;

        return TestListing::none();
    };

    $remembered->listing(Withheld::standard(), Suites::listed('Unit'), $listing);
    $remembered->listing(Withheld::standard(), Suites::listed('Unit'), $listing);
    $pending = $remembered->listings(Withheld::standard(), $starts->starting(), Suites::listed('Process'));
    $taken = $remembered->listing(Withheld::standard(), Suites::listed('Process'), $listing);
    $started = $pending->taken();
    $again = $remembered->listings(Withheld::standard(), $starts->starting(), Suites::listed('Process'))->taken();

    expect($asked)->toBe(2)
        ->and($started)->toBe([$taken])
        ->and($again)->toEqual([TestListing::of(TestIds::of(TestId::of(Suites::listed('Process')->joined())))])
        ->and($again[0])->not->toBe($taken)
        ->and($starts->asked)->toBe([[Suites::listed('Process')->joined()], [Suites::listed('Process')->joined()]]);
});

it('names the tests, describes the platform and runs a baseline afresh at each ask where pest.remember is off', function (): void {
    $remembered = new Remembered(remembers: false);
    $asked = ['named' => 0, 'described' => 0, 'ran' => 0];
    $naming = static function () use (&$asked): CannotJudge {
        ++$asked['named'];

        return CannotJudge::because('unnamed');
    };
    $describing = static function () use (&$asked): CannotJudge {
        ++$asked['described'];

        return CannotJudge::because('undescribed');
    };
    $running = static function (array $keys) use (&$asked): array {
        ++$asked['ran'];

        return array_values(array_map(static fn(): ControlRun => ControlRun::passed(Seconds::of(1.0)), $keys));
    };
    putenv(sprintf('%s=a', ChildVariable::TestsKey->value));

    try {
        $remembered->names(Withheld::standard(), $naming);
        $remembered->names(Withheld::standard(), $naming);
    } finally {
        putenv(ChildVariable::TestsKey->value);
    }

    $remembered->platform(Withheld::standard(), $describing);
    $remembered->platform(Withheld::standard(), $describing);
    $remembered->baselines(['k'], $running);
    $remembered->baselines(['k'], $running);

    expect($asked)->toBe(['named' => 2, 'described' => 2, 'ran' => 2]);
});

it('scans the codebase once for a run\'s files where it remembers, and afresh at each ask where pest.remember is off', function (bool $remembers, int $scans): void {
    $root = (string) realpath(Scratch::directory());
    $project = Project::at($root, Paths::of(Path::of('tests')), Path::of('.mutation-gate'), Path::of('vendor'));
    $scanned = 0;
    $scanning = static function () use (&$scanned, $project): Selector {
        ++$scanned;

        return Selector::over($project, new HandedOver(CoverageMap::of(), $project), Paths::none(), TestCases::unknown());
    };
    $remembered = new Remembered(remembers: $remembers);

    $first = $remembered->selector('files', $scanning);
    $again = $remembered->selector('files', $scanning);

    expect($scanned)->toBe($scans)
        ->and($again === $first)->toBe($remembers);
})->with(['remembering' => [true, 1], 'pest.remember off' => [false, 2]]);
