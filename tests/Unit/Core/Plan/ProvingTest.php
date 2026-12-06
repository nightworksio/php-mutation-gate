<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Cost\CostBasis;
use NightWorksIO\MutationGate\Core\Cost\Estimated;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Mutant\Location;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\Mutation;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\NativeIds;
use NightWorksIO\MutationGate\Core\Plan\Proving;
use NightWorksIO\MutationGate\Core\Plan\Weighed;
use NightWorksIO\MutationGate\Core\Proof\Keys;
use NightWorksIO\MutationGate\Core\Proof\MutantsLeft;
use NightWorksIO\MutationGate\Core\Proof\Proof;
use NightWorksIO\MutationGate\Core\Proof\Proofs;
use NightWorksIO\MutationGate\Core\Proof\Proven;
use NightWorksIO\MutationGate\Core\Proof\Run;
use NightWorksIO\MutationGate\Core\Proof\Unkeyed;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Time\Unmeasured;
use NightWorksIO\MutationGate\Core\Tree\Package;
use NightWorksIO\MutationGate\Core\Unit\Unit;
use NightWorksIO\MutationGate\Core\Unit\Units;
use NightWorksIO\MutationGate\Core\Verdict\MutantJudgement;
use NightWorksIO\MutationGate\Core\Verdict\UnitResult;
use NightWorksIO\MutationGate\Tests\Support\Judged;
use NightWorksIO\MutationGate\Tests\Support\Moment;

$proof = static fn(string $key, string $unit, string $run): Proof => Proof::of(
    Digest::of($key),
    Path::of($unit),
    Mutants::of(Judged::mutant($run, MutantJudgement::Killed)->mutant()),
    Run::of($run, Moment::at('2026-09-29T10:00:00Z'), Digest::of(str_repeat('b', 64))),
);
$paths = static fn(Units $units): array => array_map(static fn(Unit $unit): string => $unit->path()->value(), [...$units]);
$makeUnits = static fn(): Units => Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')), Unit::file(Path::of('src/C.php')));
$makeKeys = static fn(): Keys => Keys::none()
    ->with(Path::of('src/A.php'), Digest::of('a'))
    ->with(Path::of('src/B.php'), Digest::of('b'))
    ->with(Path::of('src/C.php'), Unkeyed::because('The runner cannot name its tests.'));

it('takes the proof whose key still matches, and runs the rest, a unit with no key always', function () use ($makeUnits, $makeKeys, $proof, $paths): void {
    $units = $makeUnits();
    $keys = $makeKeys();

    $proving = Proving::of(
        $units,
        $keys,
        Proofs::of($proof('a', 'src/A.php', 'main'), $proof('stale', 'src/B.php', 'main')),
        Proofs::none(),
        Proofs::none(),
        Proven::none(),
    );
    $proved = [...$proving->proved()];

    expect(array_map(static fn(UnitResult $result): string => sprintf('%s %s', $result->unit()->path()->value(), $result->origin()->value), $proved))
        ->toBe(['src/A.php proved'])
        ->and([...$proved[0]->mutants()][0]->nativeId())->toBe('main')
        ->and($paths($proving->toRun()))->toBe(['src/B.php', 'src/C.php'])
        ->and($proving->ownScopeProofs())->toBe(0);
});

it('takes the default branch\'s proof before the run\'s own, and says when it took its own', function () use ($makeUnits, $makeKeys, $proof): void {
    $units = $makeUnits();
    $keys = $makeKeys();

    $proving = Proving::of(
        $units,
        $keys,
        Proofs::of($proof('a', 'src/A.php', 'main')),
        Proofs::of($proof('a', 'src/A.php', 'pr'), $proof('b', 'src/B.php', 'pr')),
        Proofs::none(),
        Proven::none(),
    );
    $proved = [...$proving->proved()];

    expect([...$proved[0]->mutants()][0]->nativeId())->toBe('main')
        ->and([...$proved[1]->mutants()][0]->nativeId())->toBe('pr')
        ->and($proving->toRun())->toHaveCount(1)
        ->and($proving->ownScopeProofs())->toBe(1);
});

it('says it took nothing of its own where the default branch proved all it took', function () use ($makeUnits, $makeKeys, $proof): void {
    $units = $makeUnits();
    $keys = $makeKeys();

    $proving = Proving::of($units, $keys, Proofs::of($proof('a', 'src/A.php', 'main')), Proofs::of($proof('a', 'src/A.php', 'pr')), Proofs::none(), Proven::none());

    expect($proving->ownScopeProofs())->toBe(0);
});

it('counts every proof it took from the run\'s own scope', function () use ($makeUnits, $makeKeys, $proof, $paths): void {
    $units = $makeUnits();
    $keys = $makeKeys();

    $own = Proofs::of($proof('a', 'src/A.php', 'pr'), $proof('b', 'src/B.php', 'pr'));
    $proving = Proving::of($units, $keys, Proofs::none(), $own, Proofs::none(), Proven::none());

    expect($proving->ownScopeProofs())->toBe(2)
        ->and($proving->proved())->toHaveCount(2)
        ->and($paths($proving->toRun()))->toBe(['src/C.php']);
});

it('runs a unit whose default branch and own proofs under its key disagree', function () use ($makeUnits, $makeKeys, $paths): void {
    $units = $makeUnits();
    $keys = $makeKeys();

    $proofWith = static fn(MutantStatus $status): Proof => Proof::of(
        Digest::of('a'),
        Path::of('src/A.php'),
        Mutants::of(Mutant::of(
            MutantId::hash(Path::of('src/A.php'), 'LessThan', '', 0),
            '1',
            Location::of(Path::of('src/A.php'), Line::of(1), Line::of(1)),
            Mutation::of('LessThan', MutatorFamily::Boundary, ''),
            $status,
            Unmeasured::duration(),
        )),
        Run::of('run', Moment::at('2026-09-29T10:00:00Z'), Digest::of(str_repeat('b', 64))),
    );
    $proving = Proving::of(
        $units,
        $keys,
        Proofs::of($proofWith(MutantStatus::Killed)),
        Proofs::of($proofWith(MutantStatus::Survived)),
        Proofs::none(),
        Proven::none(),
    );

    expect($proving->proved())->toHaveCount(0)
        ->and($paths($proving->toRun()))->toBe(['src/A.php', 'src/B.php', 'src/C.php']);
});

it('carries the record of each unit it leaves to run whose key a record holds, and none of a proved or unkeyed unit', function () use ($makeUnits, $makeKeys, $proof): void {
    $proving = Proving::of(
        $makeUnits(),
        $makeKeys(),
        Proofs::of($proof('a', 'src/A.php', 'main')),
        Proofs::none(),
        Proofs::of($proof('a', 'src/A.php', 'cut'), $proof('b', 'src/B.php', 'cut'), $proof('c', 'src/C.php', 'cut')),
        Proven::none(),
    );
    $units = array_map(static fn(Proof $record): string => $record->unit()->value(), [...$proving->records()]);

    expect($units)->toBe(['src/B.php']);
});

it('names the native ids of the mutants the records of the units it leaves to run judged, and no other record\'s', function () use ($makeUnits, $makeKeys, $proof): void {
    $b = $proof('b', 'src/B.php', 'cut');
    $elsewhere = $proof('f', 'src/F.php', 'cut');
    $natives = Proven::none()->withUnfinished($b, NativeIds::of('native-b1', 'native-b2'))->withUnfinished($elsewhere, NativeIds::of('native-f'));

    $proving = Proving::of($makeUnits(), $makeKeys(), Proofs::none(), Proofs::none(), Proofs::of($b, $elsewhere), $natives);

    expect([...$proving->settled()])->toBe(['native-b1', 'native-b2']);
});

it('leaves of a unit whose record says how many mutants it left those and the ones it names no native id of, and runs any other whole', function () use ($makeUnits, $makeKeys, $proof): void {
    $weighed = static fn(string $unit): Weighed => Weighed::of(Unit::file(Path::of($unit)), Package::at(Path::root()), Estimated::of(Seconds::of(12.0), CostBasis::Learned));
    $b = $proof('b', 'src/B.php', 'cut');
    $costOfB = static fn(Proven $natives): Seconds => Proving::of($makeUnits(), $makeKeys(), Proofs::none(), Proofs::none(), Proofs::of($b), $natives)
        ->left()
        ->weighing($weighed('src/B.php'))
        ->cost();
    $named = Proven::none()->withUnfinished($b, NativeIds::of('native-b'))->leaving($b->key(), MutantsLeft::of(3));

    expect($costOfB($named))->toEqual(Seconds::of(9.0))
        ->and($costOfB(Proven::none()->withUnfinished($b, NativeIds::none())->leaving($b->key(), MutantsLeft::of(3))))->toEqual(Seconds::of(12.0))
        ->and($costOfB(Proven::none()->withUnfinished($b, NativeIds::of('native-b', 'native-more'))->leaving($b->key(), MutantsLeft::of(3))))->toEqual(Seconds::of(9.0))
        ->and($costOfB(Proven::none()->withUnfinished($b, NativeIds::of('native-b'))))->toEqual(Seconds::of(12.0))
        ->and($costOfB(Proven::none()->withUnfinished($b, NativeIds::of('native-b'))->leaving($b->key(), MutantsLeft::of(1))))->toEqual(Seconds::of(6.0))
        ->and(Proving::of($makeUnits(), $makeKeys(), Proofs::none(), Proofs::none(), Proofs::of($b), $named)->left()->weighing($weighed('src/C.php'))->cost())
        ->toEqual(Seconds::of(12.0));
});

it('runs whole a unit whose record names the native ids of some of its mutants and says it left none', function () use ($makeUnits, $makeKeys): void {
    $record = Proof::of(
        Digest::of('b'),
        Path::of('src/B.php'),
        Mutants::of(Judged::mutant('one', MutantJudgement::Survived)->mutant(), Judged::mutant('two', MutantJudgement::Survived, 'src/Other.php')->mutant()),
        Run::of('cut', Moment::at('2026-09-29T10:00:00Z'), Digest::of(str_repeat('b', 64))),
    );
    $weighed = Weighed::of(Unit::file(Path::of('src/B.php')), Package::at(Path::root()), Estimated::of(Seconds::of(12.0), CostBasis::Learned));
    $costOfB = static fn(Proven $natives): Seconds => Proving::of($makeUnits(), $makeKeys(), Proofs::none(), Proofs::none(), Proofs::of($record), $natives)
        ->left()
        ->weighing($weighed)
        ->cost();
    $named = Proven::none()->withUnfinished($record, NativeIds::of('native-one'));

    expect(count($record->ids()))->toBe(2)
        ->and($costOfB($named))->toEqual(Seconds::of(12.0))
        ->and($costOfB($named->leaving($record->key(), MutantsLeft::none())))->toEqual(Seconds::of(12.0))
        ->and($costOfB($named->leaving($record->key(), MutantsLeft::of(1))))->toEqual(Seconds::of(8.0));
});
