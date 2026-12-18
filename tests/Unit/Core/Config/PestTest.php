<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Config\ChildCoverage;
use NightWorksIO\MutationGate\Core\Config\ChildProcesses;
use NightWorksIO\MutationGate\Core\Config\Choice;
use NightWorksIO\MutationGate\Core\Config\Key;
use NightWorksIO\MutationGate\Core\Config\Pest;
use NightWorksIO\MutationGate\Core\Config\PhpCalls;
use NightWorksIO\MutationGate\Core\Config\Preloaded;
use NightWorksIO\MutationGate\Core\Config\ProjectRoot;
use NightWorksIO\MutationGate\Core\Config\SplitStream;
use NightWorksIO\MutationGate\Core\Config\StreamSharding;
use NightWorksIO\MutationGate\Core\Format\Json;
use NightWorksIO\MutationGate\Core\Format\Member;
use NightWorksIO\MutationGate\Core\Test\Group;
use NightWorksIO\MutationGate\Tests\Support\Configs;

it('lays its settings beneath the Pest runner\'s options, where the runner\'s own win', function (): void {
    $pest = Pest::of(patch: true, canary: Group::named('smoke'));

    expect($pest->beneath(Choice::of('pest', Configs::options('{}'))))
        ->toEqual(Choice::of('pest', Configs::options('{"patch": true, "canary": "smoke", "bootTail": false, "workerOpcache": true, "schemata": true, "bootMutants": true, "bootChunks": false, "narrowedKills": "vouch", "longFilter": "set", "preloaded": "fresh", "childProcesses": "serve", "childCoverage": "off", "pcovKept": [], "splitStream": {"enabled": false, "children": "cores", "changeCheck": true, "killersFirst": true, "killerStreams": false, "bootOnce": false, "reconnect": true, "judging": "whole", "fallbackOwnRun": true, "coveringTestsOnly": true, "parentDeadline": true, "deadlineBackoff": 2.0, "slowdownCarry": "shard", "firstFork": "cheapest", "partsPerProcess": 4, "reachableOnly": true, "earlyVerdicts": true}}')))
        ->and($pest->beneath(Choice::of('pest', Configs::options('{"canary": "own", "tests": ["spec"]}'))))
        ->toEqual(Choice::of('pest', Configs::options('{"patch": true, "canary": "own", "bootTail": false, "workerOpcache": true, "schemata": true, "bootMutants": true, "bootChunks": false, "narrowedKills": "vouch", "longFilter": "set", "preloaded": "fresh", "childProcesses": "serve", "childCoverage": "off", "pcovKept": [], "splitStream": {"enabled": false, "children": "cores", "changeCheck": true, "killersFirst": true, "killerStreams": false, "bootOnce": false, "reconnect": true, "judging": "whole", "fallbackOwnRun": true, "coveringTestsOnly": true, "parentDeadline": true, "deadlineBackoff": 2.0, "slowdownCarry": "shard", "firstFork": "cheapest", "partsPerProcess": 4, "reachableOnly": true, "earlyVerdicts": true}, "tests": ["spec"]}')))
        ->and(Pest::none()->beneath(Choice::of('pest', Configs::options('{}'))))
        ->toEqual(Choice::of('pest', Configs::options('{"patch": false, "canary": "mutation-canary", "bootTail": false, "workerOpcache": true, "schemata": true, "bootMutants": true, "bootChunks": false, "narrowedKills": "vouch", "longFilter": "set", "preloaded": "fresh", "childProcesses": "serve", "childCoverage": "off", "pcovKept": [], "splitStream": {"enabled": false, "children": "cores", "changeCheck": true, "killersFirst": true, "killerStreams": false, "bootOnce": false, "reconnect": true, "judging": "whole", "fallbackOwnRun": true, "coveringTestsOnly": true, "parentDeadline": true, "deadlineBackoff": 2.0, "slowdownCarry": "shard", "firstFork": "cheapest", "partsPerProcess": 4, "reachableOnly": true, "earlyVerdicts": true}}')));
});

it('leaves any other runner\'s options as they are', function (): void {
    expect(Pest::of(patch: true)->beneath(Choice::of('infection', Configs::options('{"x": 1}'))))
        ->toEqual(Choice::of('infection', Configs::options('{"x": 1}')));
});

it('boots the tail\'s workers only where pest.bootTail says so, a later layer winning, and writes what it was given', function (): void {
    $booting = Pest::of(patch: true, bootTail: true);

    expect([Pest::none()->workers()->bootTail(), $booting->workers()->bootTail(), $booting->over(Pest::of(bootTail: false))->workers()->bootTail(), $booting->over(Pest::of())->workers()->bootTail()])
        ->toBe([false, true, false, true])
        ->and($booting->beneath(Choice::of('pest', Configs::options('{}'))))
        ->toEqual(Choice::of('pest', Configs::options('{"patch": true, "canary": "mutation-canary", "bootTail": true, "workerOpcache": true, "schemata": true, "bootMutants": true, "bootChunks": false, "narrowedKills": "vouch", "longFilter": "set", "preloaded": "fresh", "childProcesses": "serve", "childCoverage": "off", "pcovKept": [], "splitStream": {"enabled": false, "children": "cores", "changeCheck": true, "killersFirst": true, "killerStreams": false, "bootOnce": false, "reconnect": true, "judging": "whole", "fallbackOwnRun": true, "coveringTestsOnly": true, "parentDeadline": true, "deadlineBackoff": 2.0, "slowdownCarry": "shard", "firstFork": "cheapest", "partsPerProcess": 4, "reachableOnly": true, "earlyVerdicts": true}}')));
});

it('writes pest.bootTail as the PHP config calls it, and nothing where it is not set', function (): void {
    expect([
        Pest::of(bootTail: true)->php(ProjectRoot::origin()),
        Pest::of(bootTail: false)->php(ProjectRoot::origin()),
        Pest::of(patch: true)->php(ProjectRoot::origin()),
    ])->toEqual([
        PhpCalls::inWith('PestWorkers::bootingTail()'),
        PhpCalls::inWith('PestWorkers::tailUnbooted()'),
        PhpCalls::inWith('Pest::patched()'),
    ]);
});

it('caches in the warm workers unless pest.workerOpcache turns it off, a later layer winning', function (): void {
    $off = Pest::of(workerOpcache: false);

    expect([Pest::none()->workers()->workerOpcache(), $off->workers()->workerOpcache(), $off->over(Pest::of(workerOpcache: true))->workers()->workerOpcache(), $off->over(Pest::of())->workers()->workerOpcache()])
        ->toBe([true, false, true, false])
        ->and($off->beneath(Choice::of('pest', Configs::options('{}'))))
        ->toEqual(Choice::of('pest', Configs::options('{"patch": false, "canary": "mutation-canary", "bootTail": false, "workerOpcache": false, "schemata": true, "bootMutants": true, "bootChunks": false, "narrowedKills": "vouch", "longFilter": "set", "preloaded": "fresh", "childProcesses": "serve", "childCoverage": "off", "pcovKept": [], "splitStream": {"enabled": false, "children": "cores", "changeCheck": true, "killersFirst": true, "killerStreams": false, "bootOnce": false, "reconnect": true, "judging": "whole", "fallbackOwnRun": true, "coveringTestsOnly": true, "parentDeadline": true, "deadlineBackoff": 2.0, "slowdownCarry": "shard", "firstFork": "cheapest", "partsPerProcess": 4, "reachableOnly": true, "earlyVerdicts": true}}')));
});

it('writes pest.workerOpcache as the PHP config calls it, and nothing where it is not set', function (): void {
    expect([
        Pest::of(workerOpcache: true)->php(ProjectRoot::origin()),
        Pest::of(workerOpcache: false)->php(ProjectRoot::origin()),
        Pest::of(patch: false, bootTail: true, workerOpcache: false)->php(ProjectRoot::origin()),
        Pest::none()->php(ProjectRoot::origin()),
    ])->toEqual([
        PhpCalls::inWith('PestWorkers::cachingInWorkers()'),
        PhpCalls::inWith('PestWorkers::uncachedInWorkers()'),
        PhpCalls::inWith('Pest::unpatched()', 'PestWorkers::bootingTail()', 'PestWorkers::uncachedInWorkers()'),
        PhpCalls::inWith(),
    ]);
});

it('compiles schemata unless pest.schemata turns them off, a later layer winning, and writes it as the PHP config calls it', function (): void {
    $off = Pest::of(schemata: false);

    expect([Pest::none()->workers()->schemata(), $off->workers()->schemata(), $off->over(Pest::of(schemata: true))->workers()->schemata(), $off->over(Pest::of())->workers()->schemata()])
        ->toBe([true, false, true, false])
        ->and($off->beneath(Choice::of('pest', Configs::options('{}'))))
        ->toEqual(Choice::of('pest', Configs::options('{"patch": false, "canary": "mutation-canary", "bootTail": false, "workerOpcache": true, "schemata": false, "bootMutants": true, "bootChunks": false, "narrowedKills": "vouch", "longFilter": "set", "preloaded": "fresh", "childProcesses": "serve", "childCoverage": "off", "pcovKept": [], "splitStream": {"enabled": false, "children": "cores", "changeCheck": true, "killersFirst": true, "killerStreams": false, "bootOnce": false, "reconnect": true, "judging": "whole", "fallbackOwnRun": true, "coveringTestsOnly": true, "parentDeadline": true, "deadlineBackoff": 2.0, "slowdownCarry": "shard", "firstFork": "cheapest", "partsPerProcess": 4, "reachableOnly": true, "earlyVerdicts": true}}')))
        ->and([Pest::of(schemata: true)->php(ProjectRoot::origin()), $off->php(ProjectRoot::origin())])
        ->toEqual([PhpCalls::inWith('PestWorkers::compilingSchemata()'), PhpCalls::inWith('PestWorkers::withoutSchemata()')]);
});

it('boots mutants\' workers unless pest.bootMutants turns it off, a later layer winning, and writes it as the PHP config calls it', function (): void {
    $off = Pest::of(bootMutants: false);

    expect([Pest::none()->workers()->bootMutants(), $off->workers()->bootMutants(), $off->over(Pest::of(bootMutants: true))->workers()->bootMutants(), $off->over(Pest::of())->workers()->bootMutants()])
        ->toBe([true, false, true, false])
        ->and($off->beneath(Choice::of('pest', Configs::options('{}'))))
        ->toEqual(Choice::of('pest', Configs::options('{"patch": false, "canary": "mutation-canary", "bootTail": false, "workerOpcache": true, "schemata": true, "bootMutants": false, "bootChunks": false, "narrowedKills": "vouch", "longFilter": "set", "preloaded": "fresh", "childProcesses": "serve", "childCoverage": "off", "pcovKept": [], "splitStream": {"enabled": false, "children": "cores", "changeCheck": true, "killersFirst": true, "killerStreams": false, "bootOnce": false, "reconnect": true, "judging": "whole", "fallbackOwnRun": true, "coveringTestsOnly": true, "parentDeadline": true, "deadlineBackoff": 2.0, "slowdownCarry": "shard", "firstFork": "cheapest", "partsPerProcess": 4, "reachableOnly": true, "earlyVerdicts": true}}')))
        ->and([Pest::of(bootMutants: true)->php(ProjectRoot::origin()), $off->php(ProjectRoot::origin())])
        ->toEqual([PhpCalls::inWith('PestWorkers::bootingMutants()'), PhpCalls::inWith('PestWorkers::mutantsUnbooted()')]);
});

it('splits its streams under the patched Pest runner compiling schemata where asked, and cuts the test files across shards unless sharding by source', function (): void {
    $pest = Choice::of('pest', Configs::options('{}'));
    $infection = Choice::of('infection', Configs::options('{}'));
    $splitting = static fn(SplitStream $split): Pest => Pest::of(patch: true, schemata: true)->over(Pest::splitting($split));

    expect($splitting(SplitStream::of(enabled: true))->splits($pest))->toBeTrue()
        ->and($splitting(SplitStream::of(enabled: true))->splitsByTests($pest))->toBeTrue()
        ->and($splitting(SplitStream::of(enabled: true, sharding: StreamSharding::Source))->splits($pest))->toBeTrue()
        ->and($splitting(SplitStream::of(enabled: true, sharding: StreamSharding::Source))->splitsByTests($pest))->toBeFalse()
        ->and($splitting(SplitStream::of(enabled: true))->splitsByTests($infection))->toBeFalse()
        ->and($splitting(SplitStream::of())->splitsByTests($pest))->toBeFalse()
        ->and(Pest::of(patch: false, schemata: true)->over(Pest::splitting(SplitStream::of(enabled: true)))->splitsByTests($pest))->toBeFalse();
});

it('judges a preloaded mutant again in a fresh run unless pest.preloaded says unjudged, a later layer winning, and writes it as the PHP config calls it', function (): void {
    $unjudged = Pest::of(preloaded: Preloaded::Unjudged);

    expect([Pest::none()->preloaded(), $unjudged->preloaded(), $unjudged->over(Pest::of(preloaded: Preloaded::Fresh))->preloaded(), $unjudged->over(Pest::of())->preloaded()])
        ->toBe([Preloaded::Fresh, Preloaded::Unjudged, Preloaded::Fresh, Preloaded::Unjudged])
        ->and($unjudged->beneath(Choice::of('pest', Configs::options('{}'))))
        ->toEqual(Choice::of('pest', Configs::options('{"patch": false, "canary": "mutation-canary", "bootTail": false, "workerOpcache": true, "schemata": true, "bootMutants": true, "bootChunks": false, "narrowedKills": "vouch", "longFilter": "set", "preloaded": "unjudged", "childProcesses": "serve", "childCoverage": "off", "pcovKept": [], "splitStream": {"enabled": false, "children": "cores", "changeCheck": true, "killersFirst": true, "killerStreams": false, "bootOnce": false, "reconnect": true, "judging": "whole", "fallbackOwnRun": true, "coveringTestsOnly": true, "parentDeadline": true, "deadlineBackoff": 2.0, "slowdownCarry": "shard", "firstFork": "cheapest", "partsPerProcess": 4, "reachableOnly": true, "earlyVerdicts": true}}')))
        ->and([Pest::of(preloaded: Preloaded::Fresh)->php(ProjectRoot::origin()), $unjudged->php(ProjectRoot::origin()), Pest::none()->php(ProjectRoot::origin())])
        ->toEqual([PhpCalls::inWith('Pest::preloadedFresh()'), PhpCalls::inWith('Pest::preloadedUnjudged()'), PhpCalls::inWith()])
        ->and([Pest::of(preloaded: Preloaded::Unjudged)->written(ProjectRoot::origin()), Pest::none()->written(ProjectRoot::origin())])
        ->toEqual([Json::object(Member::of('pest', Json::object(Member::of('preloaded', 'unjudged')))), Json::object()]);
});

it('serves a mutant to the processes its tests start unless pest.childProcesses says off, a later layer winning, and writes it as the PHP config calls it', function (): void {
    $off = Pest::of(childProcesses: ChildProcesses::Off);

    expect([Pest::none()->childProcesses(), $off->childProcesses(), $off->over(Pest::of(childProcesses: ChildProcesses::Serve))->childProcesses(), $off->over(Pest::of())->childProcesses()])
        ->toBe([ChildProcesses::Serve, ChildProcesses::Off, ChildProcesses::Serve, ChildProcesses::Off])
        ->and([Pest::of(childProcesses: ChildProcesses::Serve)->php(ProjectRoot::origin()), $off->php(ProjectRoot::origin())])
        ->toEqual([PhpCalls::inWith('PestChildren::processesServed()'), PhpCalls::inWith('PestChildren::processesOff()')])
        ->and($off->written(ProjectRoot::origin()))
        ->toEqual(Json::object(Member::of('pest', Json::object(Member::of('childProcesses', 'off')))));
});

it('counts no line a test\'s processes run unless pest.childCoverage says counted, a later layer winning, and writes it as the PHP config calls it', function (): void {
    $counted = Pest::of(childCoverage: ChildCoverage::Counted);

    expect([Pest::none()->childCoverage(), $counted->childCoverage(), $counted->over(Pest::of(childCoverage: ChildCoverage::Off))->childCoverage(), $counted->over(Pest::of())->childCoverage()])
        ->toBe([ChildCoverage::Off, ChildCoverage::Counted, ChildCoverage::Off, ChildCoverage::Counted])
        ->and([Pest::of(childCoverage: ChildCoverage::Off)->php(ProjectRoot::origin()), $counted->php(ProjectRoot::origin())])
        ->toEqual([PhpCalls::inWith('PestChildren::coverageOff()'), PhpCalls::inWith('PestChildren::coverageCounted()')])
        ->and($counted->written(ProjectRoot::origin()))
        ->toEqual(Json::object(Member::of('pest', Json::object(Member::of('childCoverage', 'counted')))))
        ->and($counted->beneath(Choice::of('pest', Configs::options('{}')))->options()->text(Key::of('childCoverage')))
        ->toBe('counted');
});

it('writes pest.canary as the PHP config calls it, beside the switches', function (): void {
    expect(Pest::of(patch: true, canary: Group::named('smoke'), schemata: false)->php(ProjectRoot::origin()))
        ->toEqual(PhpCalls::inWith('Pest::patched()', "Pest::canary('smoke')", 'PestWorkers::withoutSchemata()'));
});
