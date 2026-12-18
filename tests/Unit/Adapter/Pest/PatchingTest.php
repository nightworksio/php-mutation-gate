<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\EveryRow;
use NightWorksIO\MutationGate\Adapter\Pest\ExactRows;
use NightWorksIO\MutationGate\Adapter\Pest\GateVariable;
use NightWorksIO\MutationGate\Adapter\Pest\Patching;
use NightWorksIO\MutationGate\Adapter\Pest\PestSteps;
use NightWorksIO\MutationGate\Adapter\Pest\Project;
use NightWorksIO\MutationGate\Adapter\Pest\Selection;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamSettings;
use NightWorksIO\MutationGate\Adapter\Pest\Suite;
use NightWorksIO\MutationGate\Adapter\Pest\TestFiles;
use NightWorksIO\MutationGate\Adapter\Pest\Unpatched;
use NightWorksIO\MutationGate\Core\Config\Duplicates;
use NightWorksIO\MutationGate\Core\Config\LongFilter;
use NightWorksIO\MutationGate\Core\Config\NarrowedKillTrust;
use NightWorksIO\MutationGate\Core\Config\PestWorkers;
use NightWorksIO\MutationGate\Core\Config\Toggle;
use NightWorksIO\MutationGate\Core\Config\Toggles;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Runner\LimitBounds;
use NightWorksIO\MutationGate\Core\Runner\Multiple;
use NightWorksIO\MutationGate\Core\Test\Group;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Test\WholeSuite;
use NightWorksIO\MutationGate\Core\Time\Seconds;

it('is off unless the project patches Pest, with no canary group', function (): void {
    expect(Patching::off()->isOn())->toBeFalse()
        ->and(Patching::off()->canary())->toBe(Unpatched::Vendor);
});

it('is on with the canary group a shard opens on', function (): void {
    $patching = Patching::on(Group::named('mutation-canary'));

    expect($patching->isOn())->toBeTrue()
        ->and($patching->canary())->toEqual(Group::named('mutation-canary'));
});

it('caches in its warm workers where it is on, unless told not to, and keeps the tail\'s boot as it was', function (): void {
    $on = Patching::on(Group::named('canary'))->working(PestWorkers::of(bootTail: true));

    expect([
        $on->cachesInWorkers(),
        $on->working(PestWorkers::of(workerOpcache: false))->cachesInWorkers(),
        $on->working(PestWorkers::of(workerOpcache: false))->bootsTail(),
        $on->working(PestWorkers::of(workerOpcache: false))->working(PestWorkers::of(bootTail: true))->cachesInWorkers(),
        Patching::off()->cachesInWorkers(),
    ])->toBe([true, false, true, false, false]);
});

it('compiles schemata where it is on, unless told not to, keeping its other settings as they were', function (): void {
    $on = Patching::on(Group::named('canary'))->working(PestWorkers::of(bootTail: true))->working(PestWorkers::of(workerOpcache: false));

    expect([
        $on->schemata(),
        $on->working(PestWorkers::of(schemata: false))->schemata(),
        $on->working(PestWorkers::of(schemata: false))->bootsTail(),
        $on->working(PestWorkers::of(schemata: false))->cachesInWorkers(),
        $on->working(PestWorkers::of(schemata: false))->working(PestWorkers::of(bootTail: false))->schemata(),
        $on->working(PestWorkers::of(schemata: false))->working(PestWorkers::of(workerOpcache: true))->schemata(),
        Patching::off()->schemata(),
    ])->toBe([['MUTATION_GATE_SCHEMATA' => '1', 'MUTATION_GATE_SWITCH_GUARD' => '1'], [], true, false, [], [], []]);
});

it('boots mutants\' workers where it is on, unless told not to, keeping its other settings as they were', function (): void {
    $on = Patching::on(Group::named('canary'))->working(PestWorkers::of(bootTail: true))->working(PestWorkers::of(workerOpcache: false))->working(PestWorkers::of(schemata: false));
    $off = $on->working(PestWorkers::of(bootMutants: false));

    expect([
        $on->bootsMutants(),
        $off->bootsMutants(),
        [$off->bootsTail(), $off->cachesInWorkers(), $off->schemata()],
        $off->working(PestWorkers::of(bootTail: false))->bootsMutants(),
        $off->working(PestWorkers::of(workerOpcache: true))->bootsMutants(),
        $off->working(PestWorkers::of(schemata: true))->bootsMutants(),
        $off->working(PestWorkers::of(bootMutants: true))->bootsMutants(),
        Patching::off()->bootsMutants(),
    ])->toBe([true, false, [true, false, []], false, false, false, true, false]);
});

it('opens a run on the canary group where it is handed a map and the patch is on, or else on what judges it', function (): void {
    $canary = Group::named('mutation-canary');
    $held = Group::named('holds:src/Money.php');

    expect(Patching::on($canary)->opensOn(WholeSuite::tests(), handedAMap: true))->toEqual($canary)
        ->and(Patching::on($canary)->opensOn($held, handedAMap: false))->toEqual($held)
        ->and(Patching::off()->opensOn(WholeSuite::tests(), handedAMap: true))->toEqual(WholeSuite::tests());
});

it('tells a patched run its bounds and the start-up its run measured, and an unpatched one nothing', function (): void {
    $bounds = LimitBounds::between(Seconds::of(10.0), Seconds::of(300.0));
    $patching = Patching::on(Group::named('mutation-canary'));

    expect($patching->bounding($bounds->startingIn(Seconds::of(2.5))))->toBe([
        GateVariable::MutantFloor->value => '10.000000',
        GateVariable::MutantCap->value => '300.000000',
        GateVariable::MutantStartUp->value => '2.500000',
    ])
        ->and($patching->bounding($bounds))->not->toHaveKey(GateVariable::MutantStartUp->value)
        ->and(Patching::off()->bounding($bounds->startingIn(Seconds::of(2.5))))->toBe([])
        ->and($patching->bounding($bounds->multipliedBy(Multiple::of(4.5))))->toMatchArray([GateVariable::MutantMultiple->value => '4.500000']);
});

it('selects exactly a mutant\'s covering rows where the patch is on, and every row of their data sets where it is off', function (): void {
    $covering = TestIds::of(TestId::of('P\Tests\MoneySpec::__pest_evaluable_it_adds#dataset "one"'));

    $files = new TestFiles(Project::at((string) getcwd(), Paths::none(), Path::of('.mutation-gate'), Path::of('vendor')));

    expect(Patching::on(Group::named('mutation-canary'))->selecting($covering, Suite::of($covering)))->toEqual(Selection::exactly($covering, Suite::of($covering)))
        ->and(Patching::on(Group::named('mutation-canary'))->selection($files))->toEqual(new ExactRows($files))
        ->and(Patching::off()->selecting($covering, Suite::of($covering)))->toEqual(Selection::of($covering))
        ->and(Patching::off()->selection($files))->toEqual(new EveryRow());
});

it('splits its streams where it is on, compiles schemata and is told to, keeping its other settings as they were', function (): void {
    $splitting = StreamSettings::of(enabled: true, children: 2, changeCheck: true, killersFirst: true);
    $on = Patching::on(Group::named('canary'))->working(PestWorkers::of(bootTail: true))->splitting($splitting);

    expect([
        $on->splitsStreams(),
        $on->bootsTail(),
        $on->working(PestWorkers::of(workerOpcache: false))->splitsStreams(),
        $on->working(PestWorkers::of(schemata: false))->splitsStreams(),
        $on->working(PestWorkers::of(schemata: false))->schemata(),
        $on->splitting(StreamSettings::off())->splitsStreams(),
        $on->working(PestWorkers::of(bootMutants: false))->working(PestWorkers::of(bootTail: false))->splitsStreams(),
        Patching::off()->splitting($splitting)->splitsStreams(),
        Patching::off()->splitting($splitting)->schemata(),
    ])->toBe([true, true, true, false, [], false, true, false, []])
        ->and($on->schemata())->toBe(['MUTATION_GATE_SCHEMATA' => '1', 'MUTATION_GATE_SWITCH_GUARD' => '1', ...$splitting->variables()]);
});

it('keeps a shard\'s mutants\' workers for its next chunk only where pest.bootChunks asks and they boot and cache nothing', function (): void {
    $kept = Patching::on(Group::named('canary'))->working(PestWorkers::of(bootMutants: false))->working(PestWorkers::of(workerOpcache: false));
    $asking = PestSteps::of(Toggles::none(), NarrowedKillTrust::Vouch, LongFilter::Files, Duplicates::JudgeOnce, bootChunks: true);

    expect([
        $kept->stepping($asking)->keepsChunkWorkers(),
        $kept->keepsChunkWorkers(),
        $kept->stepping(PestSteps::of(Toggles::none(), NarrowedKillTrust::Vouch, LongFilter::Files, Duplicates::JudgeOnce))->keepsChunkWorkers(),
        $kept->working(PestWorkers::of(bootMutants: true))->stepping($asking)->keepsChunkWorkers(),
        $kept->working(PestWorkers::of(workerOpcache: true))->stepping($asking)->keepsChunkWorkers(),
        Patching::off()->stepping($asking)->keepsChunkWorkers(),
    ])->toBe([true, false, false, false, false, false]);
});

it('guards no switch of its schemata under pest.switchGuard off', function (): void {
    $patching = Patching::on(Group::named('canary'))->stepping(PestSteps::of(
        Toggles::of(Toggle::PestSwitchGuard, on: false),
        NarrowedKillTrust::Vouch,
        LongFilter::Files,
        Duplicates::JudgeOnce,
    ));

    expect($patching->schemata())->toBe(['MUTATION_GATE_SCHEMATA' => '1']);
});
