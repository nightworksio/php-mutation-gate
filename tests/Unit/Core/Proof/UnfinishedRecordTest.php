<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Format\JsonText;
use NightWorksIO\MutationGate\Core\Mutant\Location;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\Mutation;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\NativeIds;
use NightWorksIO\MutationGate\Core\Mutant\ProvedKill;
use NightWorksIO\MutationGate\Core\Proof\EncodedLedger;
use NightWorksIO\MutationGate\Core\Proof\Inputs;
use NightWorksIO\MutationGate\Core\Proof\Ledger;
use NightWorksIO\MutationGate\Core\Proof\LedgerCodec;
use NightWorksIO\MutationGate\Core\Proof\LedgerFile;
use NightWorksIO\MutationGate\Core\Proof\LedgerLimits;
use NightWorksIO\MutationGate\Core\Proof\MutantsLeft;
use NightWorksIO\MutationGate\Core\Proof\Proof;
use NightWorksIO\MutationGate\Core\Proof\Run;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Tests\Support\Moment;

$base = static fn(): Digest => Digest::of(str_repeat('e', 64));
$killedId = static fn(): MutantId => MutantId::hash(Path::of('src/Money.php'), 'Plus', "-+\n+-", 0);
$mutant = static fn(MutantId $id, string $mutator, int $line, MutantStatus $status): Mutant => Mutant::of(
    $id,
    sprintf('native-%d', $line),
    Location::of(Path::of('src/Money.php'), Line::of($line), Line::of($line)),
    Mutation::of($mutator, MutatorFamily::Arithmetic, "-+\n+-"),
    $status,
    Seconds::of(0.2),
);
// A ledger of one proof of src/Money.php: a kill with its killer, and a survivor.
$makeLedger = static fn(): Ledger => Ledger::empty()
    ->withProof(Proof::of(
        Digest::of(str_repeat('a', 64)),
        Path::of('src/Money.php'),
        Mutants::of(
            $mutant($killedId(), 'Plus', 44, MutantStatus::Killed)->killedBy(TestIds::of(TestId::of('MoneyTest::adds'))),
            $mutant(MutantId::hash(Path::of('src/Money.php'), 'Minus', "-+\n+-", 0), 'Minus', 42, MutantStatus::Survived),
        ),
        Run::of('github:1/1', Moment::at('2026-09-29T20:48:17Z'), $base()),
    )->withInputs(
        Inputs::of(Digest::of(str_repeat('1', 64)), Digest::of(str_repeat('2', 64)))
            ->withTest(Path::of('tests/MoneyTest.php'), Digest::of(str_repeat('3', 64)))
            ->takenAt(Revision::ref(str_repeat('4', 40))),
    ))
    ->atBase($base());

it('writes the records of units that did not run to the end apart from its proofs, and reads them back as it reads a proof', function () use ($makeLedger, $killedId): void {
    $ledger = $makeLedger();
    $proof = [...$ledger->proofs()][0];
    $unfinished = Proof::of(Digest::of(str_repeat('e', 64)), $proof->unit(), $proof->reported(), $proof->run())
        ->withInputs($proof->inputs());
    $readBack = LedgerFile::decode(LedgerFile::encode($ledger->withProven($ledger->proven()->withUnfinished($unfinished, NativeIds::none()))));
    $records = [...$readBack->proven()->unfinished()];

    expect($readBack->proofs())->toHaveCount(1)
        ->and(array_map(static fn(Proof $record): string => $record->key()->value(), $records))->toBe([str_repeat('e', 64)])
        ->and($records[0]->unit()->value())->toBe('src/Money.php')
        ->and(array_map(static fn(Mutant $mutant): MutantStatus => $mutant->status(), [...$records[0]->reported()]))->toBe([MutantStatus::Survived])
        ->and(array_map(static fn(ProvedKill $kill): string => $kill->id()->value(), [...$records[0]->kills()]))->toBe([$killedId()->value()])
        ->and($records[0]->kills())->toEqual([...$readBack->proofs()][0]->kills())
        ->and(LedgerFile::decode(LedgerFile::encode($readBack)))->toEqual($readBack)
        ->and([...LedgerFile::decode(LedgerFile::encode($ledger))->proven()->unfinished()])->toBe([]);
});

it('drops the records of units that did not run to the end before any proof where the ledger is past its limits', function () use ($makeLedger): void {
    $ledger = $makeLedger();
    $proof = [...$ledger->proofs()][0];
    $record = Proof::of(Digest::of(str_repeat('e', 64)), $proof->unit(), $proof->reported(), $proof->run())
        ->withInputs($proof->inputs());
    $both = $ledger->withProven($ledger->proven()->withUnfinished($record, NativeIds::none()));
    $proofsAlone = strlen(LedgerFile::encode($ledger));
    $tight = EncodedLedger::within($both, LedgerLimits::of($proofsAlone, 38_000_000, 60.0), LedgerCodec::gzipOnly());
    $roomy = EncodedLedger::within($both, LedgerLimits::standard(), LedgerCodec::gzipOnly());
    $read = static fn(EncodedLedger|CannotJudge $encoded): Ledger => $encoded instanceof EncodedLedger
        ? LedgerFile::decode($encoded->bytes())
        : Ledger::empty();

    expect($read($tight)->proofs())->toHaveCount(count($ledger->proofs()))
        ->and([...$read($tight)->proven()->unfinished()])->toBe([])
        ->and($read($roomy)->proofs())->toHaveCount(count($ledger->proofs()))
        ->and([...$read($roomy)->proven()->unfinished()])->toHaveCount(1);
});

it('keeps no record of a unit that did not run to the end where the ledger drops proofs to be within its limits', function () use ($makeLedger, $mutant, $base): void {
    $ledger = $makeLedger();
    $proof = [...$ledger->proofs()][0];
    $newer = Proof::of(
        Digest::of(str_repeat('c', 64)),
        Path::of('src/Price.php'),
        Mutants::of($mutant(MutantId::hash(Path::of('src/Price.php'), 'Times', "-*\n+/", 0), 'Times', 7, MutantStatus::Survived)),
        Run::of('github:2/1', Moment::at('2026-09-30T20:48:17Z'), $base()),
    )->withInputs($proof->inputs());
    $record = Proof::of(Digest::of(str_repeat('e', 64)), $proof->unit(), $proof->reported(), $proof->run())
        ->withInputs($proof->inputs());
    $two = $ledger->withProof($newer);
    $both = $two->withProven($two->proven()->withUnfinished($record, NativeIds::none()));
    $encoded = EncodedLedger::within($both, LedgerLimits::of(strlen(LedgerFile::encode($ledger)), 38_000_000, 60.0), LedgerCodec::gzipOnly());
    $read = $encoded instanceof EncodedLedger ? LedgerFile::decode($encoded->bytes()) : Ledger::empty();

    expect(count($two->proofs()))->toBe(2)
        ->and(strlen(LedgerFile::encode($two)))->toBeGreaterThan(strlen(LedgerFile::encode($ledger)))
        ->and(array_map(static fn(Proof $kept): string => $kept->unit()->value(), [...$read->proofs()]))->toBe(['src/Price.php'])
        ->and([...$read->proven()->unfinished()])->toBe([]);
});

it('writes the names a record alone holds beside those its proofs hold, and reads each back', function () use ($makeLedger, $mutant, $killedId): void {
    $ledger = $makeLedger();
    $proof = [...$ledger->proofs()][0];
    $timesId = MutantId::hash(Path::of('src/Price.php'), 'Times', "-*\n+/", 0);
    $record = Proof::of(
        Digest::of(str_repeat('e', 64)),
        Path::of('src/Price.php'),
        Mutants::of(
            $mutant($timesId, 'Times', 7, MutantStatus::Killed)->killedBy(TestIds::of(TestId::of('PriceTest::multiplies'))),
            $mutant(MutantId::hash(Path::of('src/Price.php'), 'Divide', "-/\n+*", 0), 'Divide', 9, MutantStatus::Survived),
        ),
        $proof->run(),
    )->withInputs(
        Inputs::of(Digest::of(str_repeat('5', 64)), Digest::of(str_repeat('6', 64)))
            ->withTest(Path::of('tests/PriceTest.php'), Digest::of(str_repeat('7', 64)))
            ->takenAt(Revision::ref(str_repeat('8', 40))),
    );
    $readBack = LedgerFile::decode(LedgerFile::encode($ledger->withProven($ledger->proven()->withUnfinished($record, NativeIds::none()))));
    $read = [...$readBack->proven()->unfinished()][0];
    $names = static fn(Proof $of): array => [
        array_map(static fn(ProvedKill $kill): array => [$kill->id()->value(), $kill->mutator(), array_map(static fn(TestId $test): string => $test->value(), [...$kill->killers()])], [...$of->kills()]),
        array_map(static fn(Mutant $reported): string => $reported->mutator(), [...$of->reported()]),
    ];

    expect($names($read))->toBe([[[$timesId->value(), 'Times', ['PriceTest::multiplies']]], ['Divide']])
        ->and($names([...$readBack->proofs()][0]))->toBe([[[$killedId()->value(), 'Plus', ['MoneyTest::adds']]], ['Minus']])
        ->and($read->inputs())->toEqual($record->inputs())
        ->and([...$readBack->proofs()][0]->inputs())->toEqual($proof->inputs());
});

it('writes the native ids of the mutants each record judged and reads them back, and a unit\'s proof drops them with its record', function () use ($makeLedger): void {
    $ledger = $makeLedger();
    $proof = [...$ledger->proofs()][0];
    $key = Digest::of(str_repeat('e', 64));
    $record = Proof::of($key, $proof->unit(), $proof->reported(), $proof->run())->withInputs($proof->inputs());
    $readBack = LedgerFile::decode(LedgerFile::encode(
        $ledger->withProven($ledger->proven()->withUnfinished($record, NativeIds::of('native-a', 'native-b'))),
    ));

    expect([...$readBack->proven()->nativesOf($key)])->toBe(['native-a', 'native-b'])
        ->and([...$readBack->proven()->withProof(Proof::of($key, $proof->unit(), $proof->reported(), $proof->run()))->nativesOf($key)])->toBe([])
        ->and([...Ledger::empty()->proven()->nativesOf($key)])->toBe([]);
});

it('writes how many mutants each record left and reads it back, and reads none where the file says none or a count below none', function () use ($makeLedger): void {
    $ledger = $makeLedger();
    $proof = [...$ledger->proofs()][0];
    $key = Digest::of(str_repeat('e', 64));
    $record = Proof::of($key, $proof->unit(), $proof->reported(), $proof->run())->withInputs($proof->inputs());
    $written = (string) gzdecode(LedgerFile::encode($ledger->withProven($ledger->proven()->withUnfinished($record, NativeIds::of('native-a'))->leaving($key, MutantsLeft::of(7)))));
    $entry = sprintf('"%s":7', $key->value());
    $leftIn = static fn(string $json): int => LedgerFile::decode((string) gzencode($json))->proven()->leftOf($key)->count();

    expect($written)->toContain($entry)
        ->and($leftIn($written))->toBe(7)
        ->and($leftIn(str_replace($entry, sprintf('"%s":-7', $key->value()), $written)))->toBe(0)
        ->and($leftIn(str_replace($entry, sprintf('"%s":"seven"', $key->value()), $written)))->toBe(0)
        ->and($leftIn(str_replace(LedgerFile::UNFINISHED_LEFT, 'elsewhere', $written)))->toBe(0)
        ->and(LedgerFile::decode(LedgerFile::encode($ledger->withProven($ledger->proven()->withUnfinished($record, NativeIds::none()))))->proven()->leftOf($key)->count())->toBe(0);
});

it('passes over a record under no key or not in shape, and reads no native id of an entry that lists none', function (string $how, int $records, array $natives) use ($makeLedger): void {
    $ledger = $makeLedger();
    $proof = [...$ledger->proofs()][0];
    $key = Digest::of(str_repeat('e', 64));
    $record = Proof::of($key, $proof->unit(), $proof->reported(), $proof->run())->withInputs($proof->inputs());
    $written = json_decode((string) gzdecode(LedgerFile::encode(
        $ledger->withProven($ledger->proven()->withUnfinished($record, NativeIds::of('native-a'))->leaving($key, MutantsLeft::of(7))),
    )), associative: true);
    $file = is_array($written) ? $written : [];
    $changed = match ($how) {
        'native ids that are no list' => [...$file, LedgerFile::UNFINISHED_NATIVES => [$key->value() => 'native-a']],
        'a key that is no digest' => [...$file, LedgerFile::UNFINISHED => ['no digest' => 'no entry']],
        'an entry not in shape' => [...$file, LedgerFile::UNFINISHED => [$key->value() => 'no entry']],
        'a section that is no map' => [...$file, LedgerFile::UNFINISHED => 'no section'],
        default => $file,
    };
    $readBack = LedgerFile::decode((string) gzencode(JsonText::compact($changed)));

    expect($readBack->proofs())->toHaveCount(1)
        ->and([...$readBack->proven()->unfinished()])->toHaveCount($records)
        ->and([...$readBack->proven()->nativesOf($key)])->toBe($natives);
})->with([
    'as written' => ['as written', 1, ['native-a']],
    'native ids that are no list' => ['native ids that are no list', 1, []],
    'a key that is no digest' => ['a key that is no digest', 0, []],
    'an entry not in shape' => ['an entry not in shape', 0, []],
    'a section that is no map' => ['a section that is no map', 0, []],
]);
