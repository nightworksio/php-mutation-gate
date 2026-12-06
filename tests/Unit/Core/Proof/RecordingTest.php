<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Mutant\Location;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\Mutant\MutantIds;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\Mutation;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\ProvedKill;
use NightWorksIO\MutationGate\Core\Mutant\ProvedKills;
use NightWorksIO\MutationGate\Core\Proof\Inputs;
use NightWorksIO\MutationGate\Core\Proof\NotRecorded;
use NightWorksIO\MutationGate\Core\Proof\Proof;
use NightWorksIO\MutationGate\Core\Proof\Recording;
use NightWorksIO\MutationGate\Core\Proof\Run;
use NightWorksIO\MutationGate\Core\Proof\Undigested;
use NightWorksIO\MutationGate\Core\Proof\Unkeyed;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Time\Instant;
use NightWorksIO\MutationGate\Core\Time\Unmeasured;

$mutant = static fn(int $line, MutantStatus $status): Mutant => Mutant::of(
    MutantId::hash(Path::of('src/Money.php'), 'Plus', sprintf('-%d', $line), 0),
    sprintf('%d', $line),
    Location::of(Path::of('src/Money.php'), Line::of($line), Line::of($line)),
    Mutation::of('Plus', MutatorFamily::Arithmetic, sprintf('-%d', $line)),
    $status,
    Unmeasured::duration(),
);
$makeRun = static fn(): Run => Run::of('github:5813/1', Instant::at(new DateTimeImmutable('2026-09-29T20:48:17Z')), Digest::of(str_repeat('b', 64)));

it('records a unit that ran to the end, survivors, timeouts and all', function () use ($mutant, $makeRun): void {
    $run = $makeRun();

    $mutants = Mutants::of($mutant(1, MutantStatus::Killed), $mutant(2, MutantStatus::Survived), $mutant(3, MutantStatus::TimedOut));

    $inputs = Inputs::of(Digest::sha256Of('source'), Digest::sha256Of('mutation'));

    expect(Recording::of(Digest::of('9c1e'), Path::of('src/Money.php'), $mutants, MutantIds::none(), $run, $inputs, ProvedKills::none()))
        ->toEqual(Proof::of(Digest::of('9c1e'), Path::of('src/Money.php'), $mutants, $run)->withInputs($inputs));
});

it('records nothing of a unit with no key', function () use ($mutant, $makeRun): void {
    $run = $makeRun();

    $mutants = Mutants::of($mutant(1, MutantStatus::Killed));

    expect(Recording::of(Unkeyed::because('There is no git.'), Path::of('src/Money.php'), $mutants, MutantIds::none(), $run, Undigested::proof(), ProvedKills::none()))
        ->toEqual(NotRecorded::because('There is no git.'));
});

it('keeps no proof of a unit with a mutant left unjudged, only the record of the mutants it judged', function () use ($mutant, $makeRun): void {
    $run = $makeRun();
    $killed = $mutant(1, MutantStatus::Killed);

    $mutants = Mutants::of($killed, $mutant(2, MutantStatus::Unjudged));

    expect(Recording::of(Digest::of('9c1e'), Path::of('src/Money.php'), $mutants, MutantIds::none(), $run, Undigested::proof(), ProvedKills::none()))
        ->toEqual(NotRecorded::unfinished(
            'src/Money.php did not run to the end: 1 of its mutants are unjudged, flaky or fail unmutated.',
            Proof::of(Digest::of('9c1e'), Path::of('src/Money.php'), Mutants::of($killed), $run)->withInputs(Undigested::proof()),
        ));
});

it('records nothing of a unit that judged none of its mutants', function () use ($mutant, $makeRun): void {
    $mutants = Mutants::of($mutant(1, MutantStatus::Unjudged), $mutant(2, MutantStatus::FailsUnmutated));

    expect(Recording::of(Digest::of('9c1e'), Path::of('src/Money.php'), $mutants, MutantIds::none(), $makeRun(), Undigested::proof(), ProvedKills::none()))
        ->toEqual(NotRecorded::because('src/Money.php did not run to the end: 2 of its mutants are unjudged, flaky or fail unmutated.'));
});

it('keeps no flaky mutant in the record of a unit, counting each unfinished mutant once', function () use ($mutant, $makeRun): void {
    $run = $makeRun();

    $killed = $mutant(1, MutantStatus::Killed);
    $flaky = $mutant(2, MutantStatus::Survived);
    $unjudged = $mutant(3, MutantStatus::Unjudged);
    $mutants = Mutants::of($killed, $flaky, $unjudged);

    expect(Recording::of(Digest::of('9c1e'), Path::of('src/Money.php'), $mutants, MutantIds::of($flaky->id(), $unjudged->id()), $run, Undigested::proof(), ProvedKills::none()))
        ->toEqual(NotRecorded::unfinished(
            'src/Money.php did not run to the end: 2 of its mutants are unjudged, flaky or fail unmutated.',
            Proof::of(Digest::of('9c1e'), Path::of('src/Money.php'), Mutants::of($killed), $run)->withInputs(Undigested::proof()),
        ));
});

it('keeps no mutant whose tests fail without it in the record of a unit', function () use ($mutant, $makeRun): void {
    $run = $makeRun();
    $killed = $mutant(1, MutantStatus::Killed);
    $mutants = Mutants::of($killed, $mutant(2, MutantStatus::FailsUnmutated));

    expect(Recording::of(Digest::of('9c1e'), Path::of('src/Money.php'), $mutants, MutantIds::none(), $run, Undigested::proof(), ProvedKills::none()))
        ->toEqual(NotRecorded::unfinished(
            'src/Money.php did not run to the end: 1 of its mutants are unjudged, flaky or fail unmutated.',
            Proof::of(Digest::of('9c1e'), Path::of('src/Money.php'), Mutants::of($killed), $run)->withInputs(Undigested::proof()),
        ));
});

it('keeps the kills an earlier run\'s record of the unit holds, in its proof or in its record', function () use ($mutant, $makeRun): void {
    $run = $makeRun();
    $kills = ProvedKills::of(ProvedKill::of(
        MutantId::hash(Path::of('src/Money.php'), 'Plus', '-9', 0),
        Path::of('src/Money.php'),
        Line::of(9),
        'Plus',
        TestIds::of(TestId::of('MoneyTest::adds')),
    ));
    $killed = $mutant(1, MutantStatus::Killed);
    $finished = Mutants::of($killed);
    $cut = Mutants::of($killed, $mutant(2, MutantStatus::Unjudged));

    expect(Recording::of(Digest::of('9c1e'), Path::of('src/Money.php'), $finished, MutantIds::none(), $run, Undigested::proof(), $kills))
        ->toEqual(Proof::held(Digest::of('9c1e'), Path::of('src/Money.php'), $finished, $kills, $run)->withInputs(Undigested::proof()))
        ->and(Recording::of(Digest::of('9c1e'), Path::of('src/Money.php'), $cut, MutantIds::none(), $run, Undigested::proof(), $kills))
        ->toEqual(NotRecorded::unfinished(
            'src/Money.php did not run to the end: 1 of its mutants are unjudged, flaky or fail unmutated.',
            Proof::held(Digest::of('9c1e'), Path::of('src/Money.php'), $finished, $kills, $run)->withInputs(Undigested::proof()),
        ));
});
