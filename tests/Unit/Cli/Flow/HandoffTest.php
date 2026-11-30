<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Filesystem\Directory;
use NightWorksIO\MutationGate\Adapter\Process\Forked;
use NightWorksIO\MutationGate\Adapter\Process\Running;
use NightWorksIO\MutationGate\Cli\Flow\HandedEach;
use NightWorksIO\MutationGate\Cli\Flow\HandedWhole;
use NightWorksIO\MutationGate\Cli\Flow\Handoff;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMapFile;
use NightWorksIO\MutationGate\Core\Coverage\HandoffLimits;
use NightWorksIO\MutationGate\Core\Coverage\Unplaced;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Format\Gzip;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Order\Enclosing;
use NightWorksIO\MutationGate\Core\Order\KillHistory;
use NightWorksIO\MutationGate\Core\Order\Kills;
use NightWorksIO\MutationGate\Core\Order\Ranking;
use NightWorksIO\MutationGate\Core\Plan\Considered;
use NightWorksIO\MutationGate\Core\Plan\Plan;
use NightWorksIO\MutationGate\Core\Plan\Shard;
use NightWorksIO\MutationGate\Core\Plan\ShardId;
use NightWorksIO\MutationGate\Core\Plan\Shards;
use NightWorksIO\MutationGate\Core\Proof\Keys;
use NightWorksIO\MutationGate\Core\Proof\KillHistoryFile;
use NightWorksIO\MutationGate\Core\Proof\SubsumptionFile;
use NightWorksIO\MutationGate\Core\Runner\Forking;
use NightWorksIO\MutationGate\Core\Subsumption\Subsumption;
use NightWorksIO\MutationGate\Core\Test\Group;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Tree\Package;
use NightWorksIO\MutationGate\Core\Unit\Unit;
use NightWorksIO\MutationGate\Core\Unit\Units;
use NightWorksIO\MutationGate\Core\Written;
use NightWorksIO\MutationGate\Tests\Support\GzipBomb;
use NightWorksIO\MutationGate\Tests\Support\HandedMaps;
use NightWorksIO\MutationGate\Tests\Support\Scratch;

afterEach(function (): void {
    Scratch::sweep();
});

/** A plan of two shards: one file, and one held directory. */
$makePlan = static fn(): Plan => Plan::of(Revision::ref('head'), Digest::sha256Of('base'), Keys::none(), Shards::of(
    Shard::of(
        ShardId::of(1),
        Package::at(Path::root()),
        Units::of(Unit::file(Path::of('src/Money.php'))),
        Seconds::of(1.0),
        'one',
    ),
    Shard::of(
        ShardId::of(2),
        Package::at(Path::root()),
        Units::of(Unit::held(Path::of('src/Held'), Group::named('holds:src/Held'))),
        Seconds::of(1.0),
        'two',
    ),
));

/** A map of the files of both shards, and of two no shard mutates. */
$makeMap = static fn(): CoverageMap => CoverageMap::of()
    ->covered(Path::of('src/Money.php'), Line::of(3), TestId::of('MoneyTest::adds'))
    ->covered(Path::of('src/Held/A.php'), Line::of(4), TestId::of('HeldTest::a'))
    ->covered(Path::of('src/Held/B.php'), Line::of(5), TestId::of('HeldTest::b'))
    ->covered(Path::of('src/HeldToo.php'), Line::of(6), TestId::of('HeldTooTest::c'))
    ->covered(Path::of('src/Other.php'), Line::of(7), TestId::of('OtherTest::d'))
    ->timed(TestId::of('MoneyTest::adds'), Seconds::of(0.5));

it('hands each shard the lines of its own files alone, with every test and its time', function () use (
    $makePlan,
    $makeMap,
): void {
    $plan = $makePlan();
    $map = $makeMap();

    $handoff = new Handoff(Directory::at(Scratch::directory()), HandedMaps::limits());

    $handed = static fn(Paths $files): CoverageMap|CannotJudge => CoverageMapFile::decode(
        CoverageMapFile::encode($map->onlyFor($files), Unplaced::map()),
        HandedMaps::limits(),
    );
    $written = $handoff->write($plan, $map, KillHistory::none(), Unplaced::map());
    $held = $handoff->read(ShardId::of(2));

    expect($written)->toEqual(Written::to('.mutation-gate/coverage'))
        ->and($handoff->read(ShardId::of(1)))->toEqual($handed(Paths::of(Path::of('src/Money.php'))))
        ->and($held)->toEqual($handed(Paths::of(Path::of('src/Held/A.php'), Path::of('src/Held/B.php'))))
        ->and($held instanceof CoverageMap ? $held->files() : $held)
        ->toEqual(Paths::of(Path::of('src/Held/A.php'), Path::of('src/Held/B.php')))
        ->and($held instanceof CoverageMap ? $held->durations()->of(TestId::of('MoneyTest::adds')) : $held)
        ->toEqual(Seconds::of(0.5));
});

it('writes each map where run reads it, as the gate\'s own format', function () use ($makePlan, $makeMap): void {
    $plan = $makePlan();
    $map = $makeMap();

    $project = Scratch::directory();
    new Handoff(Directory::at($project), HandedMaps::limits())->write($plan, $map, KillHistory::none(), Unplaced::map());

    expect(file_exists(sprintf('%s/.mutation-gate/coverage/shard-1/map.json.gz', $project)))->toBeTrue()
        ->and(file_exists(sprintf('%s/.mutation-gate/coverage/shard-2/map.json.gz', $project)))->toBeTrue();
});

it('cannot hand a shard a map it cannot write', function () use ($makePlan, $makeMap): void {
    $plan = $makePlan();
    $map = $makeMap();

    $project = Scratch::directory();
    Scratch::write($project, '.mutation-gate/coverage/shard-2/map.json.gz/blocked', '');

    expect(new Handoff(Directory::at($project), HandedMaps::limits())->write($plan, $map, KillHistory::none(), Unplaced::map()))
        ->toEqual(CannotJudge::because(
            sprintf('%s/.mutation-gate/coverage/shard-2/map.json.gz could not be written.', $project),
        ));
});

it('hands every shard the plan\'s whole map, beside the maps of each shard\'s own files', function () use (
    $makePlan,
    $makeMap,
): void {
    $plan = $makePlan();
    $map = $makeMap();

    $project = Scratch::directory();
    new Handoff(Directory::at($project), HandedMaps::limits())->write($plan, $map, KillHistory::none(), Unplaced::map());

    expect(file_get_contents(sprintf('%s/.mutation-gate/coverage/map.json.gz', $project)))
        ->toBe(CoverageMapFile::encode($map, Unplaced::map()));
});

it('leaves the map every shard opens on where the runner readied one, and removes an earlier plan\'s where it readied none', function () use (
    $makePlan,
    $makeMap,
): void {
    $project = Scratch::directory();
    $opened = sprintf('%s/.mutation-gate/coverage/opened/map.json.gz', $project);
    $readied = CoverageMap::of()->covered(Path::of('src/Money.php'), Line::of(9), TestId::of('MoneyTest::adds'));
    $handoff = new Handoff(Directory::at($project), HandedMaps::limits());

    $handoff->write($makePlan(), $makeMap(), KillHistory::none(), Unplaced::map(), opened: $readied);
    $left = file_get_contents($opened);
    $handoff->write($makePlan(), $makeMap(), KillHistory::none(), Unplaced::map());

    expect($left)->toBe(CoverageMapFile::encode($readied, Unplaced::map()))
        ->and(file_exists($opened))->toBeFalse()
        ->and(Handoff::opened())->toEqual(Path::of('.mutation-gate/coverage/opened'));
});

it('cannot hand the shards a map to open on it cannot write', function () use ($makePlan, $makeMap): void {
    $project = Scratch::directory();
    Scratch::write($project, '.mutation-gate/coverage/opened/map.json.gz/blocked', '');

    expect(new Handoff(Directory::at($project), HandedMaps::limits())->write($makePlan(), $makeMap(), KillHistory::none(), Unplaced::map(), opened: CoverageMap::of()))
        ->toEqual(CannotJudge::because(
            sprintf('%s/.mutation-gate/coverage/opened/map.json.gz could not be written.', $project),
        ));
});

it('writes nothing where the runner could not ready the map every shard opens on', function () use ($makePlan, $makeMap): void {
    $project = Scratch::directory();
    $unready = CannotJudge::because('The runner could not ready it.');

    expect(new Handoff(Directory::at($project), HandedMaps::limits())->write($makePlan(), $makeMap(), KillHistory::none(), Unplaced::map(), opened: $unready))
        ->toBe($unready)
        ->and(file_exists(sprintf('%s/.mutation-gate/coverage/map.json.gz', $project)))->toBeFalse();
});

it('cannot hand the shards a whole map it cannot write', function () use ($makePlan, $makeMap): void {
    $plan = $makePlan();
    $map = $makeMap();

    $project = Scratch::directory();
    Scratch::write($project, '.mutation-gate/coverage/map.json.gz/blocked', '');

    expect(new Handoff(Directory::at($project), HandedMaps::limits())->write($plan, $map, KillHistory::none(), Unplaced::map()))
        ->toEqual(CannotJudge::because(
            sprintf('%s/.mutation-gate/coverage/map.json.gz could not be written.', $project),
        ))
        ->and(file_exists(sprintf('%s/.mutation-gate/coverage/shard-1/map.json.gz', $project)))->toBeFalse();
});

it('hands the whole map a child wrote beside the readying, byte for byte as the plan writes it itself', function () use ($makePlan, $makeMap): void {
    $forked = Scratch::directory();
    $itself = Scratch::directory();
    $whole = HandedWhole::begun(Directory::at($forked), $makeMap(), Unplaced::map(), NotGiven::value(), Gzip::LEVEL, Forked::besideTheGate(...));

    $handed = new Handoff(Directory::at($forked), HandedMaps::limits())->write($makePlan(), $makeMap(), KillHistory::none(), Unplaced::map(), whole: $whole);
    new Handoff(Directory::at($itself), HandedMaps::limits())->write($makePlan(), $makeMap(), KillHistory::none(), Unplaced::map());

    expect($handed)->toBeInstanceOf(Written::class)
        ->and(file_get_contents(sprintf('%s/.mutation-gate/coverage/map.json.gz', $forked)))
        ->toBe(file_get_contents(sprintf('%s/.mutation-gate/coverage/map.json.gz', $itself)));
})->skip(fn(): bool => ! Forking::isAvailable(), 'The process cannot fork.');

it('has a child write the whole map while the plan goes on, before it is asked what the writing came to', function () use ($makeMap): void {
    $project = Scratch::directory();
    $file = sprintf('%s/.mutation-gate/coverage/map.json.gz', $project);
    $whole = HandedWhole::begun(Directory::at($project), $makeMap(), Unplaced::map(), NotGiven::value(), Gzip::LEVEL, Forked::besideTheGate(...));

    for ($look = 0; $look < 400 && ! is_file($file); $look++) {
        Running::awaitAny(Seconds::of(0.025));
        clearstatcache();
    }

    expect(is_file($file))->toBeTrue()
        ->and($whole->left())->toEqual(Written::to('.mutation-gate/coverage/map.json.gz'));
})->skip(fn(): bool => ! Forking::isAvailable(), 'The process cannot fork.');

it('writes the whole map itself, once asked, where no child could be forked for it', function () use ($makeMap): void {
    $project = Scratch::directory();
    $file = sprintf('%s/.mutation-gate/coverage/map.json.gz', $project);
    $whole = HandedWhole::begun(Directory::at($project), $makeMap(), Unplaced::map(), NotGiven::value(), Gzip::LEVEL, NotGiven::value(...));
    $before = is_file($file);

    expect($whole->left())->toEqual(Written::to($file))
        ->and([$before, is_file($file)])->toBe([false, true]);
});

it('removes the whole map a child wrote where the runner could not ready the map every shard opens on', function () use ($makePlan, $makeMap): void {
    $project = Scratch::directory();
    $unready = CannotJudge::because('The runner could not ready it.');
    $whole = HandedWhole::begun(Directory::at($project), $makeMap(), Unplaced::map(), NotGiven::value(), Gzip::LEVEL, Forked::besideTheGate(...));

    expect(new Handoff(Directory::at($project), HandedMaps::limits())->write($makePlan(), $makeMap(), KillHistory::none(), Unplaced::map(), opened: $unready, whole: $whole))
        ->toBe($unready)
        ->and(file_exists(sprintf('%s/.mutation-gate/coverage/map.json.gz', $project)))->toBeFalse();
})->skip(fn(): bool => ! Forking::isAvailable(), 'The process cannot fork.');

it('writes the whole map itself where its child wrote none, and says why it cannot either', function () use ($makePlan, $makeMap): void {
    $project = Scratch::directory();
    Scratch::write($project, '.mutation-gate/coverage/map.json.gz/blocked', '');
    $whole = HandedWhole::begun(Directory::at($project), $makeMap(), Unplaced::map(), NotGiven::value(), Gzip::LEVEL, Forked::besideTheGate(...));

    expect(new Handoff(Directory::at($project), HandedMaps::limits())->write($makePlan(), $makeMap(), KillHistory::none(), Unplaced::map(), whole: $whole))
        ->toEqual(CannotJudge::because(
            sprintf('%s/.mutation-gate/coverage/map.json.gz could not be written.', $project),
        ));
})->skip(fn(): bool => ! Forking::isAvailable(), 'The process cannot fork.');

it('reads each shard\'s map in their order as it reads one, a map handed to several shards decoded once and shared', function () use (
    $makePlan,
    $makeMap,
): void {
    $project = Scratch::directory();
    $handoff = new Handoff(Directory::at($project), HandedMaps::limits());
    $handoff->write($makePlan(), $makeMap(), KillHistory::none(), Unplaced::map());
    Scratch::write($project, '.mutation-gate/coverage/shard-3/map.json.gz', (string) file_get_contents(
        sprintf('%s/.mutation-gate/coverage/shard-1/map.json.gz', $project),
    ));

    $handed = new HandedEach($handoff, Directory::at($project), HandedMaps::limits());
    $read = iterator_to_array($handed->read(...array_map(ShardId::of(...), [1, 2, 3, 4, 5])), preserve_keys: true);
    $each = $handed->read(ShardId::of(1), ShardId::of(2), ShardId::of(1));
    $held = WeakReference::create($each->current());
    $each->next();
    $second = WeakReference::create($each->current());
    $each->next();

    expect(array_keys($read))->toBe([0, 1, 2, 3, 4])
        ->and($held->get())->toBeInstanceOf(CoverageMap::class)
        ->and($second->get())->toBeNull()
        ->and($read[4])->toEqual($handoff->read(ShardId::of(5)))
        ->and($read[0])->toBe($read[2])
        ->and($read[0])->toEqual($handoff->read(ShardId::of(1)))
        ->and($read[1])->toEqual($handoff->read(ShardId::of(2)))
        ->and($read[1])->not->toEqual($read[0])
        ->and($read[3])->toEqual($handoff->read(ShardId::of(4)))
        ->and($read[3])->toBeInstanceOf(CannotJudge::class);
});

it('says a shard was handed no map where there is none', function (): void {
    expect(new Handoff(Directory::at(Scratch::directory()), HandedMaps::limits())->read(ShardId::of(4)))->toEqual(CannotJudge::because(
        'Shard 4 was handed no coverage map at .mutation-gate/coverage/shard-4/map.json.gz. '
        . 'Hand every job the plan\'s .mutation-gate/coverage.',
    ));
});

it('cannot read a map that is not a file, or not a map', function (): void {
    $project = Scratch::directory();
    Scratch::write($project, '.mutation-gate/coverage/shard-1/map.json.gz/blocked', '');
    Scratch::write($project, '.mutation-gate/coverage/shard-2/map.json.gz', 'not a map');
    $handoff = new Handoff(Directory::at($project), HandedMaps::limits());

    expect($handoff->read(ShardId::of(1)))->toEqual(CannotJudge::because(
        sprintf('%s/.mutation-gate/coverage/shard-1/map.json.gz could not be read.', $project),
    ))
        ->and($handoff->read(ShardId::of(2)))->toBeInstanceOf(CannotJudge::class);
});

it('hands each shard the kill history of its own files\' functions, beside its map', function () use (
    $makePlan,
    $makeMap,
): void {
    $plan = $makePlan();
    $map = $makeMap();

    $project = Scratch::directory();
    $mutant = MutantId::hash(Path::of('src/Money.php'), 'Plus', '@@ @@', 0);
    $ranked = Ranking::of(Kills::of(TestId::of('MoneyTest::adds'), 2));
    $history = KillHistory::none()
        ->withMutant($mutant, $ranked)
        ->withFunction(Enclosing::named(Path::of('src/Money.php'), 'add'), $ranked)
        ->withFunction(Enclosing::named(Path::of('src/Held/A.php'), 'a'), $ranked)
        ->withFunction(Enclosing::named(Path::of('src/Other.php'), 'd'), $ranked);
    $handoff = new Handoff(Directory::at($project), HandedMaps::limits());
    $handoff->write($plan, $map, $history, Unplaced::map());

    expect($handoff->history(ShardId::of(1)))
        ->toEqual($history->onlyIn(Paths::of(Path::of('src/Money.php'))))
        ->and($handoff->history(ShardId::of(2)))
        ->toEqual($history->onlyIn(Paths::of(Path::of('src/Held/A.php'), Path::of('src/Held/B.php'))))
        ->and(file_get_contents(sprintf('%s/.mutation-gate/coverage/shard-1/killers.json', $project)))
        ->toBe(KillHistoryFile::encode($history->onlyIn(Paths::of(Path::of('src/Money.php')))));
});

it('reads a shard handed no kill history as one no test has killed anything in', function (): void {
    expect(new Handoff(Directory::at(Scratch::directory()), HandedMaps::limits())->history(ShardId::of(1)))->toEqual(KillHistory::none());
});

it('cannot read a kill history that is not one, or not a file', function (): void {
    $project = Scratch::directory();
    Scratch::write($project, '.mutation-gate/coverage/shard-1/killers.json', 'not a history');
    Scratch::write($project, '.mutation-gate/coverage/shard-2/killers.json/blocked', '');
    $handoff = new Handoff(Directory::at($project), HandedMaps::limits());

    expect($handoff->history(ShardId::of(1)))->toBeInstanceOf(CannotJudge::class)
        ->and($handoff->history(ShardId::of(2)))->toEqual(CannotJudge::because(
            sprintf('%s/.mutation-gate/coverage/shard-2/killers.json could not be read.', $project),
        ));
});

it('cannot hand a shard a kill history it cannot write', function () use ($makePlan, $makeMap): void {
    $plan = $makePlan();
    $map = $makeMap();

    $project = Scratch::directory();
    Scratch::write($project, '.mutation-gate/coverage/shard-1/killers.json/blocked', '');

    expect(new Handoff(Directory::at($project), HandedMaps::limits())->write($plan, $map, KillHistory::none(), Unplaced::map()))
        ->toEqual(CannotJudge::because(
            sprintf('%s/.mutation-gate/coverage/shard-1/killers.json could not be written.', $project),
        ));
});

it('hands the verdict the lines of every unit the plan considered, run, proved or carried', function () use (
    $makePlan,
    $makeMap,
): void {
    $plan = $makePlan();
    $map = $makeMap()->covered(Path::of('src/Kept/C.php'), Line::of(8), TestId::of('KeptTest::e'));

    $considered = $plan->considering(
        Considered::everything()
            ->proving(Units::of(Unit::file(Path::of('src/HeldToo.php')), Unit::held(Path::of('src/Kept'), Group::named('holds:src/Kept'))))
            ->carrying(Units::of(Unit::file(Path::of('src/Gone.php')))),
    );
    $handoff = new Handoff(Directory::at(Scratch::directory()), HandedMaps::limits());
    $handoff->write($considered, $map, KillHistory::none(), Unplaced::map());
    $handed = $handoff->forVerdict();

    expect($handed instanceof CoverageMap ? $handed->files() : $handed)->toEqual(Paths::of(
        Path::of('src/Money.php'),
        Path::of('src/Held/A.php'),
        Path::of('src/Held/B.php'),
        Path::of('src/HeldToo.php'),
        Path::of('src/Kept/C.php'),
    ))
        ->and($handed instanceof CoverageMap ? $handed->durations()->of(TestId::of('MoneyTest::adds')) : $handed)
        ->toEqual(Seconds::of(0.5));
});

it('says the verdict was handed no map where there is none, and cannot read one that is not a map', function (): void {
    $project = Scratch::directory();
    $handoff = new Handoff(Directory::at($project), HandedMaps::limits());
    $missing = $handoff->forVerdict();
    Scratch::write($project, '.mutation-gate/coverage/verdict/map.json.gz', 'not a map');

    expect($missing)->toEqual(CannotJudge::because(
        'The verdict was handed no coverage map at .mutation-gate/coverage/verdict/map.json.gz. '
        . 'Hand it the plan\'s .mutation-gate/coverage.',
    ))
        ->and($handoff->forVerdict())->toBeInstanceOf(CannotJudge::class);
});

it('cannot hand the verdict a map it cannot write', function () use ($makePlan, $makeMap): void {
    $plan = $makePlan();
    $map = $makeMap();

    $project = Scratch::directory();
    Scratch::write($project, '.mutation-gate/coverage/verdict/map.json.gz/blocked', '');

    expect(new Handoff(Directory::at($project), HandedMaps::limits())->write($plan, $map, KillHistory::none(), Unplaced::map()))
        ->toEqual(CannotJudge::because(
            sprintf('%s/.mutation-gate/coverage/verdict/map.json.gz could not be written.', $project),
        ));
});

it('reads a shard\'s or the verdict\'s map past the compressed limit as none, taking no more of it than a byte past', function (): void {
    $project = Scratch::directory();
    Scratch::sized($project, '.mutation-gate/coverage/shard-1/map.json.gz', 512 * 1_048_576);
    Scratch::sized($project, '.mutation-gate/coverage/verdict/map.json.gz', 512 * 1_048_576);
    $handoff = new Handoff(Directory::at($project), HandoffLimits::of(1_000, 100_000, 300));
    $past = static fn(string $file): CannotJudge => CannotJudge::because(sprintf(
        '%s/.mutation-gate/coverage/%s/map.json.gz is past 1000 bytes, so it is not read.',
        $project,
        $file,
    ));
    $before = memory_get_usage();
    memory_reset_peak_usage();

    expect($handoff->read(ShardId::of(1)))->toEqual($past('shard-1'))
        ->and($handoff->forVerdict())->toEqual($past('verdict'))
        ->and(memory_get_peak_usage() - $before)->toBeLessThan(1_048_576);
});

it('reads a handed map within the limits it is given', function (): void {
    $project = Scratch::directory();
    Scratch::write($project, '.mutation-gate/coverage/shard-1/map.json.gz', GzipBomb::of(64 * 1_048_576));

    expect(new Handoff(Directory::at($project), HandoffLimits::of(1_000_000, 2_000_000, 1_000))->read(ShardId::of(1)))
        ->toEqual(CannotJudge::because('The coverage map inflates to more than 2000000 bytes.'));
});

it('reads a handed map within this process\'s limits', function (): void {
    expect(Handoff::limits())->toEqual(HandoffLimits::under(ini_get('memory_limit')));
});

it('hands each shard which mutant subsumes which in its own files, where the run holds subsumed mutants back, and nothing else', function () use (
    $makePlan,
    $makeMap,
): void {
    $money = MutantId::hash(Path::of('src/Money.php'), 'Plus', "-a\n+b\n", 0);
    $by = MutantId::hash(Path::of('src/Money.php'), 'Plus', "-a\n+c\n", 0);
    $other = MutantId::hash(Path::of('src/Other.php'), 'Plus', "-a\n+b\n", 0);
    $held = Subsumption::none()->with(Path::of('src/Money.php'), $money, $by)->with(Path::of('src/Other.php'), $other, $by);
    $holding = Scratch::directory();
    $handing = new Handoff(Directory::at($holding), HandedMaps::limits());
    $handing->write($makePlan(), $makeMap(), KillHistory::none(), Unplaced::map(), held: $held);
    $free = new Handoff(Directory::at(Scratch::directory()), HandedMaps::limits());
    $free->write($makePlan(), $makeMap(), KillHistory::none(), Unplaced::map());

    expect($handing->subsumption(ShardId::of(1)))->toEqual(Subsumption::none()->with(Path::of('src/Money.php'), $money, $by))
        ->and($handing->subsumption(ShardId::of(2)))->toEqual(Subsumption::none())
        ->and(file_get_contents(sprintf('%s/.mutation-gate/coverage/shard-1/subsumption.json', $holding)))
        ->toBe(SubsumptionFile::encode($held->onlyIn(Paths::of(Path::of('src/Money.php')))))
        ->and($free->subsumption(ShardId::of(1)))->toEqual(NotGiven::value());
});

it('cannot read what subsumes what where it is not that, or not a file, and cannot hand it where it cannot write it', function () use (
    $makePlan,
    $makeMap,
): void {
    $project = Scratch::directory();
    Scratch::write($project, '.mutation-gate/coverage/shard-1/subsumption.json', 'not json');
    Scratch::write($project, '.mutation-gate/coverage/shard-2/subsumption.json/blocked', '');
    $handoff = new Handoff(Directory::at($project), HandedMaps::limits());
    $blocked = Scratch::directory();
    Scratch::write($blocked, '.mutation-gate/coverage/shard-1/subsumption.json/blocked', '');

    expect($handoff->subsumption(ShardId::of(1)))->toBeInstanceOf(CannotJudge::class)
        ->and($handoff->subsumption(ShardId::of(2)))->toEqual(CannotJudge::because(
            sprintf('%s/.mutation-gate/coverage/shard-2/subsumption.json could not be read.', $project),
        ))
        ->and(new Handoff(Directory::at($blocked), HandedMaps::limits())->write(
            $makePlan(),
            $makeMap(),
            KillHistory::none(),
            Unplaced::map(),
            held: Subsumption::none(),
        ))->toBeInstanceOf(CannotJudge::class);
});
