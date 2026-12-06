<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Analysis\AnalyserHistories;
use NightWorksIO\MutationGate\Core\Analysis\AnalyserHistory;
use NightWorksIO\MutationGate\Core\Analysis\CheckTime;
use NightWorksIO\MutationGate\Core\Analysis\RejectionRate;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Change\CannotTell;
use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\Config\LearnedBounds;
use NightWorksIO\MutationGate\Core\Config\Name;
use NightWorksIO\MutationGate\Core\Cost\JobTimes;
use NightWorksIO\MutationGate\Core\Cost\MutatorTallies;
use NightWorksIO\MutationGate\Core\Cost\ShardsAtOnce;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Format\Gzip;
use NightWorksIO\MutationGate\Core\Format\JsonText;
use NightWorksIO\MutationGate\Core\Format\Node;
use NightWorksIO\MutationGate\Core\Format\TooLarge;
use NightWorksIO\MutationGate\Core\Heat\FunctionSpan;
use NightWorksIO\MutationGate\Core\Heat\FunctionSpans;
use NightWorksIO\MutationGate\Core\Matrix\MatrixKind;
use NightWorksIO\MutationGate\Core\Mutant\Location;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\Mutation;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\NativeIds;
use NightWorksIO\MutationGate\Core\Mutant\ProvedKill;
use NightWorksIO\MutationGate\Core\Mutant\ProvedKills;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Order\Enclosing;
use NightWorksIO\MutationGate\Core\Order\KillHistory;
use NightWorksIO\MutationGate\Core\Order\Kills;
use NightWorksIO\MutationGate\Core\Order\RankedMutant;
use NightWorksIO\MutationGate\Core\Order\Ranking;
use NightWorksIO\MutationGate\Core\Proof\Bases;
use NightWorksIO\MutationGate\Core\Proof\EncodedLedger;
use NightWorksIO\MutationGate\Core\Proof\GateRelease;
use NightWorksIO\MutationGate\Core\Proof\Inputs;
use NightWorksIO\MutationGate\Core\Proof\JudgingRun;
use NightWorksIO\MutationGate\Core\Proof\LastRun;
use NightWorksIO\MutationGate\Core\Proof\Ledger;
use NightWorksIO\MutationGate\Core\Proof\LedgerCodec;
use NightWorksIO\MutationGate\Core\Proof\LedgerFile;
use NightWorksIO\MutationGate\Core\Proof\LedgerLimits;
use NightWorksIO\MutationGate\Core\Proof\LimitHistory;
use NightWorksIO\MutationGate\Core\Proof\MutantsLeft;
use NightWorksIO\MutationGate\Core\Proof\Passed;
use NightWorksIO\MutationGate\Core\Proof\PassedRecord;
use NightWorksIO\MutationGate\Core\Proof\Proof;
use NightWorksIO\MutationGate\Core\Proof\Proofs;
use NightWorksIO\MutationGate\Core\Proof\Run;
use NightWorksIO\MutationGate\Core\Proof\RunProfile;
use NightWorksIO\MutationGate\Core\Proof\ScopeRuns;
use NightWorksIO\MutationGate\Core\Proof\Timing;
use NightWorksIO\MutationGate\Core\Proof\Timings;
use NightWorksIO\MutationGate\Core\Proof\Uncommitted;
use NightWorksIO\MutationGate\Core\Proof\Unproved;
use NightWorksIO\MutationGate\Core\Pruning\Survival;
use NightWorksIO\MutationGate\Core\Runner\Multiple;
use NightWorksIO\MutationGate\Core\Subsumption\Subsumption;
use NightWorksIO\MutationGate\Core\Test\SuiteName;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Time\Instant;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Tests\Support\Decoded;
use NightWorksIO\MutationGate\Tests\Support\Growth;
use NightWorksIO\MutationGate\Tests\Support\Gunzipped;
use NightWorksIO\MutationGate\Tests\Support\JudgedCommits;
use NightWorksIO\MutationGate\Tests\Support\Moment;
use NightWorksIO\MutationGate\Tests\Support\PruningCases;
use NightWorksIO\MutationGate\Tests\Support\Subsumed;
use NightWorksIO\MutationGate\Tests\Support\Tallies;

$keyA = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
$keyB = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
$base = 'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee';
$makeKilledId = static fn(): MutantId => MutantId::hash(Path::of('src/Money.php'), 'Plus', "-+\n+-", 0);
$makeMinusId = static fn(): MutantId => MutantId::hash(Path::of('src/Money.php'), 'Minus', "-+\n+-", 0);
$makeSurvivedId = static fn(): MutantId => MutantId::hash(Path::of('src/Money.php'), 'LessThan', "-<\n+<=", 0);

// A killed mutant as a run reports it, in full.
$killedBy = static fn(MutantId $id, string $mutator, int $line): Mutant => Mutant::of(
    $id,
    sprintf('native-%d', $line),
    Location::of(Path::of('src/Money.php'), Line::of($line), Line::of($line)),
    Mutation::of($mutator, MutatorFamily::Arithmetic, "-+\n+-"),
    MutantStatus::Killed,
    Seconds::of(0.2),
);
// A killed mutant as a ledger reads it back: only its id, line, mutator and killers.
$proved = static fn(MutantId $id, string $mutator, int $line, TestIds $killers): ProvedKill => ProvedKill::of(
    $id,
    Path::of('src/Money.php'),
    Line::of($line),
    $mutator,
    $killers,
);
$makeKilled = static fn(): Mutant => $killedBy($makeKilledId(), 'Plus', 44);
$survived = static fn(): Mutant => Mutant::of(
    $makeSurvivedId(),
    '9a0b7e',
    Location::of(Path::of('src/Money.php'), Line::of(42), Line::of(42)),
    Mutation::of('LessThan', MutatorFamily::Boundary, "-<\n+<="),
    MutantStatus::Survived,
    Seconds::of(0.4),
);
$at = static fn(string $instant): Instant => Moment::at($instant);
$run = static fn(string $id, string $instant, string $at = ''): Run => Run::of($id, Moment::at($instant), Digest::of($at === '' ? $base : $at));

$ledgerOf = static fn(Proof $money): Ledger => Ledger::empty()
    ->withProof($money)
    ->withProof(Proof::of(Digest::of($keyB), Path::of('src/B.php'), Mutants::none(), $run('github:2/1', '2026-09-29T21:00:00Z')))
    ->withTimings(Timings::of(Timing::of(Path::of('src/Money.php'), Seconds::of(12.4), 'infection', $at('2026-09-29T20:48:17Z'))))
    ->atBase(Digest::of($base))
    ->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708'), 'mutation-gate', 0)))
    ->withLearned(KillHistory::none()
        ->withMutant($makeKilledId(), Ranking::of(
            Kills::of(TestId::of('MoneyTest::adds'), 3),
            Kills::of(TestId::of('TaxTest::rounds'), 1),
        ))
        ->withFunction(
            Enclosing::named(Path::of('src/Money.php'), 'add'),
            Ranking::of(Kills::of(TestId::of('TaxTest::rounds'), 2)),
        ));
$adds = static fn(): TestIds => TestIds::of(TestId::of('MoneyTest::adds'));
$both = static fn(): TestIds => TestIds::of(TestId::of('CartTest::totals'), TestId::of('MoneyTest::adds'));
// The ledger as a run leaves it: every mutant in full.
// What the proof of src/Money.php records of its inputs.
$makeUncommitted = static fn(): Inputs => Inputs::of(Digest::of(str_repeat('1', 64)), Digest::of(str_repeat('2', 64)))
    ->withTest(Path::of('tests/MoneyTest.php'), Digest::of(str_repeat('3', 64)));
$inputs = static fn(): Inputs => $makeUncommitted()->takenAt(Revision::ref(str_repeat('4', 40)));
$makeLedger = static fn(): Ledger => $ledgerOf(Proof::of(Digest::of($keyA), Path::of('src/Money.php'), Mutants::of(
    $makeKilled()->killedBy($adds()),
    $survived(),
    $killedBy($makeMinusId(), 'Minus', 45)->killedBy($both()),
    $makeKilled(),
), $run('github:1/1', '2026-09-29T20:48:17Z'))->withInputs($inputs()));
// The same ledger read back: the survivor in full, and each kill as the ledger proved it.
$makeReadBack = static fn(): Ledger => $ledgerOf(Proof::held(
    Digest::of($keyA),
    Path::of('src/Money.php'),
    Mutants::of($survived()),
    ProvedKills::of(
        $proved($makeKilledId(), 'Plus', 44, $adds()),
        $proved($makeMinusId(), 'Minus', 45, $both()),
        $proved($makeKilledId(), 'Plus', 44, TestIds::none()),
    ),
    $run('github:1/1', '2026-09-29T20:48:17Z'),
)->withInputs($inputs()));

// The ledger's file as data, to change one entry of and write back.
$data = static function () use ($makeLedger): array {
    $ledger = $makeLedger();

    $json = Gunzipped::of(LedgerFile::encode($ledger));
    $data = json_decode($json, associative: true);

    return is_array($data) ? $data : [];
};
$written = static fn(array $file): string => Gzip::pack(JsonText::compact($file));
// The same ledger as format 4 wrote it: its tests listed, each base by its digest, and each mutant's ranking by its id.
$formatFour = static fn(): array => [
    ...$data(),
    'format' => 4,
    'tests' => ['MoneyTest::adds', 'CartTest::totals', 'TaxTest::rounds'],
    'proofs' => array_map(
        static fn(mixed $proof): array => [...is_array($proof) ? $proof : [], 'base' => $base],
        is_array($data()['proofs']) ? $data()['proofs'] : [],
    ),
    'killers' => [
        'mutants' => [$makeKilledId()->value() => [[0, 3], [2, 1]]],
        'functions' => ['src/Money.php' => ['add' => [[2, 2]]]],
    ],
];

it('writes compact JSON, gzipped: the newest proofs first, at their base\'s index, killed mutants as tuples with their killers, survivors in full, tests under their classes, and the kill history placed where the proofs record it', function () use ($makeLedger, $keyA, $keyB, $base, $makeKilledId, $makeMinusId, $makeSurvivedId): void {
    $ledger = $makeLedger();
    $killedId = $makeKilledId();
    $minusId = $makeMinusId();
    $survivedId = $makeSurvivedId();

    expect(Gunzipped::of(LedgerFile::encode($ledger)))->toBe(JsonText::compact([
        'format' => 5,
        'bases' => [$base],
        'mutators' => ['Plus', 'Minus'],
        'tests' => ['MoneyTest' => ['adds'], 'CartTest' => ['totals'], 'TaxTest' => ['rounds']],
        'inputs' => [
            'mutation' => [str_repeat('2', 64)],
            'tests' => [['tests/MoneyTest.php', str_repeat('3', 64)]],
            'commits' => [str_repeat('4', 40)],
        ],
        'proofs' => [
            $keyB => ['unit' => 'src/B.php', 'base' => 0, 'at' => '2026-09-29T21:00:00Z', 'run' => 'github:2/1', 'mutants' => []],
            $keyA => [
                'unit' => 'src/Money.php',
                'base' => 0,
                'at' => '2026-09-29T20:48:17Z',
                'run' => 'github:1/1',
                'mutants' => [
                    [$killedId->value(), 44, 0, [0]],
                    [
                        'id' => $survivedId->value(),
                        'native' => '9a0b7e',
                        'file' => 'src/Money.php',
                        'line' => 42,
                        'end' => 42,
                        'mutator' => 'LessThan',
                        'family' => 'boundary',
                        'diff' => "-<\n+<=",
                        'status' => 'survived',
                        'seconds' => 0.4,
                    ],
                    [$minusId->value(), 45, 1, [1, 0]],
                    [$killedId->value(), 44, 0, []],
                ],
                'digests' => ['source' => str_repeat('1', 64), 'mutation' => 0, 'tests' => [0], 'commit' => 0],
            ],
        ],
        'timings' => ['src/Money.php' => ['seconds' => 12.4, 'runner' => 'infection', 'at' => '2026-09-29T20:48:17Z']],
        'killers' => [
            'placed' => [[1, 0, [[0, 3], [2, 1]]]],
            'mutants' => new stdClass(),
            'functions' => ['src/Money.php' => ['add' => [[2, 2]]]],
        ],
        'passed' => ['commit' => '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708', 'check' => 'mutation-gate', 'ownScopeProofs' => 0],
    ]));
});

it('writes an empty ledger as empty lists and maps and no passing commit', function (): void {
    expect(Gunzipped::of(LedgerFile::encode(Ledger::empty())))
        ->toBe('{"format":5,"bases":[],"mutators":[],"tests":{},"inputs":{"mutation":[],"tests":[],"commits":[]},"proofs":{},"timings":{},"killers":{"mutants":{},"functions":{}}}');
});

it('reads back the ledger it wrote, each killed mutant as the kill it proves', function () use ($makeLedger, $makeReadBack): void {
    $ledger = $makeLedger();
    $readBack = $makeReadBack();

    expect(LedgerFile::decode(LedgerFile::encode($ledger)))->toEqual($readBack)
        ->and(LedgerFile::decode(LedgerFile::encode($readBack)))->toEqual($readBack);
});

it('writes the gate that measured each timing, reads it back, and reads none from an entry that names none', function (): void {
    $measured = Timing::of(Path::of('src/Money.php'), Seconds::of(12.4), 'pest', Moment::at('2026-09-29T20:48:17Z'))
        ->measuredBy(GateRelease::spelt('nightworksio/mutation-gate 1.2.0'));
    $unnamed = Timing::of(Path::of('src/Tax.php'), Seconds::of(3.0), 'pest', $measured->at());
    $read = LedgerFile::decode(LedgerFile::encode(Ledger::empty()->withTimings(Timings::of($measured, $unnamed))));
    $gates = [];

    foreach ($read->timings() as $timing) {
        $gates[$timing->unit()->value()] = $timing->gate()->value();
    }

    expect($gates)->toBe(['src/Money.php' => 'nightworksio/mutation-gate 1.2.0', 'src/Tax.php' => '']);
});

it('keeps two proofs as new as each other in the order it held them', function () use ($run, $base): void {
    $proof = static fn(string $key): Proof => Proof::of(Digest::of($key), Path::of('src/A.php'), Mutants::none(), $run('local', '2026-09-29T20:00:00Z'));
    $ledger = Ledger::empty()->withProof($proof(str_repeat('c', 64)))->withProof($proof(str_repeat('1', 64)))->atBase(Digest::of($base));

    $json = Gunzipped::of(LedgerFile::encode($ledger));

    expect(array_keys(Node::decode($json)->field('proofs')->entries()))
        ->toBe([str_repeat('c', 64), str_repeat('1', 64)]);
});

it('writes the functions a proof names and reads them back, and none for a proof that names none', function () use ($run, $base): void {
    $spans = FunctionSpans::of(FunctionSpan::of('Money::add', Line::of(4), Line::of(7)));
    $named = Proof::of(Digest::of(str_repeat('c', 64)), Path::of('src/A.php'), Mutants::none(), $run('local', '2026-09-29T20:00:00Z'));
    $ledger = Ledger::empty()->withProof($named->withFunctions($spans))->withProof(
        Proof::of(Digest::of(str_repeat('1', 64)), Path::of('src/B.php'), Mutants::none(), $run('local', '2026-09-29T20:00:00Z')),
    )->atBase(Digest::of($base));
    $read = LedgerFile::decode(LedgerFile::encode($ledger))->proofs()->newest();
    $a = $read->of(Path::of('src/A.php'));
    $b = $read->of(Path::of('src/B.php'));

    expect($a instanceof Proof ? $a->functions() : null)->toEqual($spans)
        ->and($b instanceof Proof ? $b->functions() : null)->toEqual(FunctionSpans::none());
});

it('keeps only the proofs of the five bases its runs saw most recently', function () use ($run): void {
    $bases = array_map(static fn(int $at): string => hash('sha256', sprintf('base %d', $at)), range(1, 6));
    $ledger = Ledger::empty();

    foreach ($bases as $base) {
        $ledger = $ledger
            ->withProof(Proof::of(Digest::of(hash('sha256', $base)), Path::of('src/A.php'), Mutants::none(), $run('local', '2026-09-29T20:00:00Z', $base)))
            ->atBase(Digest::of($base));
    }

    $read = LedgerFile::decode(LedgerFile::encode($ledger->atBase(Digest::of($bases[2]))));

    expect($read->bases())->toEqual(Bases::of(...array_map(Digest::of(...), [$bases[2], $bases[5], $bases[4], $bases[3], $bases[1]])))
        ->and($read->proofs())->toHaveCount(5)
        ->and($read->proofs()->has(Digest::of(hash('sha256', $bases[0]))))->toBeFalse()
        ->and($read->proofs()->provesAt(Digest::of($bases[1])))->toBeTrue()
        ->and($read->proofs()->provesAt(Digest::of($bases[0])))->toBeFalse();
});

it('keeps at most the newest twenty thousand proofs of its bases', function () use ($run, $base): void {
    $proofs = [Proof::of(Digest::of(str_repeat('0', 64)), Path::of('src/Old.php'), Mutants::none(), $run('old', '2026-01-01T00:00:00Z'))];

    for ($made = 1; $made <= 20_000; $made++) {
        $proofs[] = Proof::of(Digest::of(hash('sha256', sprintf('%d', $made))), Path::of('src/New.php'), Mutants::none(), $run('new', '2026-09-29T20:00:00Z'));
    }

    $kept = LedgerFile::decode(LedgerFile::encode(Ledger::empty()->withProofs(Proofs::of(...$proofs))->atBase(Digest::of($base))))->proofs();

    expect($kept)->toHaveCount(20_000)
        ->and($kept->has(Digest::of(str_repeat('0', 64))))->toBeFalse()
        ->and($kept->has(Digest::of(hash('sha256', '20000'))))->toBeTrue();
});

it('reads a proof that records no digests of its inputs as it is', function () use ($makeReadBack): void {
    $readBack = $makeReadBack();

    $undigested = $readBack->withProof(Proof::held(
        Digest::of(str_repeat('a', 64)),
        Path::of('src/Money.php'),
        Mutants::none(),
        ProvedKills::none(),
        Run::of('github:1/1', Moment::at('2026-09-29T20:48:17Z'), Digest::of(str_repeat('e', 64))),
    ));
    $read = LedgerFile::decode(LedgerFile::encode($undigested));

    expect($read->proofs()->proofFor(Digest::of(str_repeat('a', 64))))->toEqual($undigested->proofs()->proofFor(Digest::of(str_repeat('a', 64))))
        ->and(count($read->proofs()))->toBe(2);
});

it('reads a file of another format, or no ledger at all, as an empty ledger', function (string $file): void {
    expect(LedgerFile::decode($file))->toEqual(Ledger::empty());
})->with([
    'the first format' => [fn(): string => Gzip::pack('{"format": 1, "proofs": {}, "timings": {}, "passed": "206b4e0"}')],
    'the second format' => [fn(): string => Gzip::pack('{"format": 2, "bases": [], "mutators": [], "proofs": {}, "timings": {}}')],
    'the third format, whose proofs do not say what kind of run made them' => [fn(): string => Gzip::pack('{"format": 3, "bases": [], "mutators": [], "proofs": {}, "timings": {}}')],
    'the fifth format' => [fn(): string => Gzip::pack('{"format": 5, "bases": [], "mutators": [], "proofs": {}, "timings": {}}')],
    'the fourth format, not gzipped' => ['{"format": 4, "bases": [], "mutators": [], "proofs": {}, "timings": {}, "passed": "206b4e0"}'],
    'a format written as text' => [fn(): string => Gzip::pack('{"format": "4", "passed": "206b4e0"}')],
    'no format' => [fn(): string => Gzip::pack('{"passed": "206b4e0"}')],
    'text that is not JSON' => [fn(): string => Gzip::pack('{"format": 4, "passed": ')],
    'a gzip stream cut short' => [fn(): string => substr(Gzip::pack('{"format": 4, "passed": "206b4e0"}'), 0, 20)],
    'nothing' => [''],
]);

it('says why a file holds no ledger it reads: no whole gzip stream, or another format', function (
    string $file,
    string $why,
): void {
    expect(LedgerFile::read($file, LedgerLimits::standard(), LedgerCodec::gzipOnly()))->toEqual(CannotJudge::because($why));
})->with([
    'the first format' => [fn(): string => Gzip::pack('{"format": 1, "proofs": {}}'), 'The ledger is of a format this gate does not read.'],
    'the third format' => [fn(): string => Gzip::pack('{"format": 3, "proofs": {}}'), 'The ledger is of a format this gate does not read.'],
    'the sixth format' => [fn(): string => Gzip::pack('{"format": 6, "proofs": {}}'), 'The ledger is of a format this gate does not read.'],
    'text that is not JSON' => [fn(): string => Gzip::pack('{"format": 4, "passed": '), 'The ledger is of a format this gate does not read.'],
    'not gzipped' => ['{"format": 4, "proofs": {}}', 'The ledger is not a whole gzip stream.'],
]);

it('reads a ledger within the limits, and says one that inflates past them is too large', function () use ($makeLedger): void {
    $ledger = $makeLedger();

    $bytes = LedgerFile::encode($ledger);
    $inflated = strlen(Gunzipped::of($bytes));

    expect(LedgerFile::read($bytes, LedgerLimits::of(strlen($bytes), $inflated, 60.0), LedgerCodec::gzipOnly()))->toEqual(LedgerFile::decode($bytes))
        ->and(LedgerFile::decode($bytes)->proofs())->toHaveCount(count($ledger->proofs()))
        ->and(LedgerFile::read($bytes, LedgerLimits::of(strlen($bytes), $inflated - 1, 60.0), LedgerCodec::gzipOnly()))
        ->toEqual(TooLarge::because(sprintf('The ledger inflates to more than %d bytes.', $inflated - 1)))
        ->and(LedgerFile::read($bytes, LedgerLimits::of(strlen($bytes) - 1, $inflated, 60.0), LedgerCodec::gzipOnly()))
        ->toEqual(TooLarge::because(sprintf('it is larger than %d bytes', strlen($bytes) - 1)));
});

it('writes no commit for inputs that stand for none, and reads them back so', function () use ($run, $keyA, $base, $makeUncommitted): void {
    $uncommitted = $makeUncommitted();

    $proof = Proof::of(Digest::of($keyA), Path::of('src/Money.php'), Mutants::of(), $run('github:1/1', '2026-09-29T20:48:17Z'))
        ->withInputs($uncommitted);
    $written = LedgerFile::encode(Ledger::empty()->withProof($proof)->atBase(Digest::of($base)));
    $read = LedgerFile::decode($written)->proofs()->proofFor(Digest::of($keyA));

    expect($read instanceof Proof ? $read->inputs() : $read)->toEqual($uncommitted)
        ->and($uncommitted->commit())->toEqual(Uncommitted::tree())
        ->and(Gunzipped::of($written))->not->toContain('"commit"');
});

it('drops every proof that points into a list of the ledger\'s inputs whose entries are not all well formed', /** @param array<int, mixed> $entries */ function (string $list, array $entries) use ($data, $written, $makeLedger, $keyA): void {
    $ledger = $makeLedger();

    $file = $data();
    $file['inputs'] = [...['mutation' => [str_repeat('2', 64)], 'tests' => [['tests/MoneyTest.php', str_repeat('3', 64)]], 'commits' => [str_repeat('4', 40)]], $list => $entries];

    expect(LedgerFile::decode($written($file)))->toEqual($ledger->withProven($ledger->proven()->withoutProof(Digest::of($keyA))));
})->with([
    'a mutation digest that is not a SHA-256' => ['mutation', fn(): array => [str_repeat('2', 64), 'abc']],
    'a test file with no digest' => ['tests', fn(): array => [['tests/MoneyTest.php', str_repeat('3', 64)], ['tests/TaxTest.php']]],
    'a test file whose digest is not a SHA-256' => ['tests', [['tests/MoneyTest.php', 'abc']]],
    'a commit that is not a full commit id' => ['commits', fn(): array => [str_repeat('4', 40), 'HEAD']],
]);

it('drops a proof that is not well formed and keeps the rest', function (Closure $spoil) use ($data, $written, $makeLedger, $keyA, $keyB): void {
    $ledger = $makeLedger();

    $file = $data();
    $file['proofs'] = $spoil($file['proofs'], $keyA);
    $read = LedgerFile::decode($written($file));

    expect($read->withLearned(KillHistory::none()))->toEqual($ledger->withProven($ledger->proven()->withoutProof(Digest::of($keyA)))->withLearned(KillHistory::none()))
        ->and($read->proofs()->has(Digest::of($keyB)))->toBeTrue()
        ->and([...$read->learned()->killers()->functions()])->toEqual([...$ledger->learned()->killers()->functions()]);
})->with([
    'a key that is not a SHA-256' => [static fn(array $proofs, string $key): array => [...$proofs, strtoupper($key) => $proofs[$key], $key => null]],
    'a unit that is not text' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['unit' => null]])],
    'a base that is not a SHA-256' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['base' => 'EEEE']])],
    'a base that is not text' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['base' => null]])],
    'an instant that is not one' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['at' => 'yesterday']])],
    'no run' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['run' => 5]])],
    'a matrix that is not full' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['matrix' => 'first-killer']])],
    'mutants that are not a list' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['mutants' => 'none']])],
    'a killed mutant whose killers are not a list' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['mutants' => [0 => [3 => null]]]])],
    'a killed mutant of five fields' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['mutants' => [0 => [4 => 'more']]]])],
    'a killed mutant killed by a test not listed' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['mutants' => [0 => [3 => [0 => 7]]]]])],
    'a source digest that is not a SHA-256' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['digests' => ['source' => 'abc']]])],
    'a mutation digest that is no index' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['digests' => ['mutation' => null]]])],
    'a mutation digest past the ledger\'s inputs' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['digests' => ['mutation' => 1]]])],
    'a test digest past the ledger\'s inputs' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['digests' => ['tests' => [0 => 5]]]])],
    'a commit that is no index' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['digests' => ['commit' => 'HEAD']]])],
    'a commit past the ledger\'s inputs' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['digests' => ['commit' => 4]]])],
    'test digests that are not a map' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['digests' => ['tests' => 'none']]])],
    'a killed mutant whose id is not one' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['mutants' => [0 => [0 => 'xyz']]]])],
    'a killed mutant on no line' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['mutants' => [0 => [1 => 0]]]])],
    'a killed mutant of a mutator there is not' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['mutants' => [0 => [2 => 2]]]])],
    'a killed mutant kept in full' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['mutants' => [1 => ['status' => 'killed']]]])],
    'a full record with a family there is not' => [static fn(array $proofs, string $key): array => array_replace_recursive($proofs, [$key => ['mutants' => [1 => ['family' => 'nope']]]])],
]);

it('drops every proof, and the kill history, that point into a list whose names are not all names', /** @param array<int|string, int|string> $names */ function (string $list, array $names) use ($data, $written, $makeLedger, $keyA): void {
    $ledger = $makeLedger();

    $file = [...$data(), $list => $names];
    $dropped = $ledger->withProven($ledger->proven()->withoutProof(Digest::of($keyA)));

    expect(LedgerFile::decode($written($file)))
        ->toEqual($list === 'tests' ? $dropped->withLearned(KillHistory::none()) : $dropped);
})->with([
    'a mutator that is not text' => ['mutators', ['Plus', 7]],
    'mutators not in a list' => ['mutators', ['plus' => 'Plus']],
    'a test that is not text' => ['tests', ['MoneyTest::adds', 7]],
    'tests not in a list' => ['tests', ['adds' => 'MoneyTest::adds']],
]);

it('drops a base that is not a SHA-256, and reads bases that are not a list as none', function () use ($data, $written, $base): void {
    expect(LedgerFile::decode($written([...$data(), 'bases' => ['nope', $base, 7]]))->bases())->toEqual(Bases::of(Digest::of($base)))
        ->and(LedgerFile::decode($written([...$data(), 'bases' => 'none']))->bases())->toEqual(Bases::none());
});

it('drops a timing that is not well formed and keeps a timing of no time at all', function () use ($data, $written, $at): void {
    $file = $data();
    $file['timings'] = [
        'src/Negative.php' => ['seconds' => -0.5, 'runner' => 'pest', 'at' => '2026-09-29T20:00:00Z'],
        'src/Text.php' => ['seconds' => 'long', 'runner' => 'pest', 'at' => '2026-09-29T20:00:00Z'],
        'src/NoRunner.php' => ['seconds' => 1.0, 'at' => '2026-09-29T20:00:00Z'],
        'src/NoInstant.php' => ['seconds' => 1.0, 'runner' => 'pest', 'at' => 'yesterday'],
        'src/Nothing.php' => ['seconds' => 0.0, 'runner' => 'pest', 'at' => '2026-09-29T20:00:00Z'],
    ];

    expect(iterator_to_array(LedgerFile::decode($written($file))->timings(), preserve_keys: false))
        ->toEqual([Timing::of(Path::of('src/Nothing.php'), Seconds::of(0.0), 'pest', $at('2026-09-29T20:00:00Z'))]);
});

it('reads proofs and timings that are not maps as none, and keeps what else it holds', function () use ($data, $written, $base, $makeLedger): void {
    $ledger = $makeLedger();

    $file = [...$data(), 'proofs' => 7, 'timings' => 'none'];
    $functions = KillHistory::none()->withFunctions(...$ledger->learned()->killers()->functions());

    expect(LedgerFile::decode($written($file)))->toEqual(Ledger::empty()->atBase(Digest::of($base))->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708'), 'mutation-gate', 0)))->withLearned($functions));
});

it('drops each kill pair that is not well formed, a ranking left with none, and an entry under no name', function () use ($data, $written, $makeKilledId): void {
    $killedId = $makeKilledId();

    $file = $data();
    $file['killers'] = [
        'mutants' => [
            $killedId->value() => [[0, 3], [9, 1], [1, 0], [1, 2, 3], ['0', 1], 'pair', [2, 1]],
            'not an id' => [[0, 1]],
            str_repeat('f', 12) => [[9, 1]],
        ],
        'functions' => [
            'src/Money.php' => ['add' => [[1, 1]], 'none' => [[0, -1]], 'many' => 'pairs'],
            '' => ['add' => [[0, 1]]],
            'src/Cart.php' => 'functions',
        ],
    ];

    expect(LedgerFile::decode($written($file))->learned()->killers())->toEqual(KillHistory::none()
        ->withMutant($killedId, Ranking::of(
            Kills::of(TestId::of('MoneyTest::adds'), 3),
            Kills::of(TestId::of('TaxTest::rounds'), 1),
        ))
        ->withFunction(
            Enclosing::named(Path::of('src/Money.php'), 'add'),
            Ranking::of(Kills::of(TestId::of('CartTest::totals'), 1)),
        ))
        ->and(LedgerFile::decode($written([...$data(), 'killers' => ['mutants' => 7, 'functions' => []]]))->learned()->killers())
        ->toEqual(KillHistory::none());
});

it('writes the kill history of the mutants its kept proofs hold, and of every function', function () use ($makeLedger, $makeKilledId): void {
    $ledger = $makeLedger();
    $killedId = $makeKilledId();

    $gone = MutantId::hash(Path::of('src/Gone.php'), 'Plus', "-+\n+-", 0);
    $history = $ledger->learned()->killers()->withMutant($gone, Ranking::of(Kills::of(TestId::of('GoneTest::goes'), 1)));

    $read = LedgerFile::decode(LedgerFile::encode($ledger->withLearned($history)))->learned()->killers();

    expect(array_map(static fn(RankedMutant $ranked): string => $ranked->mutant()->value(), [...$read->mutants()]))
        ->toBe([$killedId->value()]);
});

it('reads a passing record that is not well formed as none', function (array|int|string $passed) use ($data, $written, $makeReadBack): void {
    $readBack = $makeReadBack();

    $file = [...$data(), 'passed' => $passed];
    $read = LedgerFile::decode($written($file));

    expect($read->runs()->passed())->toEqual(Ledger::empty()->runs()->passed())
        ->and($read->proofs())->toEqual($readBack->proofs());
})->with([
    'a bare commit' => ['206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708'],
    'a number' => [7],
    'a commit that is not text' => [['commit' => 7, 'check' => 'mutation-gate', 'ownScopeProofs' => 0]],
    'a commit git would read as an option' => [['commit' => '--output=/tmp/x', 'check' => 'mutation-gate', 'ownScopeProofs' => 0]],
    'a commit that is not its full id' => [['commit' => '206b4e0', 'check' => 'mutation-gate', 'ownScopeProofs' => 0]],
    'a check that is not text' => [['commit' => '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708', 'check' => null, 'ownScopeProofs' => 0]],
    'no count of own proofs' => [['commit' => '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708', 'check' => 'mutation-gate']],
    'a count below none' => [['commit' => '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708', 'check' => 'mutation-gate', 'ownScopeProofs' => -1]],
    'a count that is not whole' => [['commit' => '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708', 'check' => 'mutation-gate', 'ownScopeProofs' => 1.5]],
    'own-scope coverage that is not true' => [['commit' => '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708', 'check' => 'mutation-gate', 'ownScopeProofs' => 0, 'ownScopeCoverage' => false]],
    'an instant that is not one' => [['commit' => '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708', 'check' => 'mutation-gate', 'ownScopeProofs' => 0, 'at' => '2026-10-10']],
    'an instant that is not text' => [['commit' => '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708', 'check' => 'mutation-gate', 'ownScopeProofs' => 0, 'at' => 20261010]],
]);

it('reads back when a passing verdict passed, and one without the field as one that does not say', function () use ($makeLedger, $data, $written): void {
    $ledger = $makeLedger();

    $passed = Passed::of(Revision::ref('5eeca8f0a1b2c3d4e5f60718293a4b5c6d7e8f90'), 'mutation / verdict', 0)
        ->passedAt(Instant::at(new DateTimeImmutable('2026-10-10T07:30:00Z')));
    $plain = LedgerFile::decode($written([...$data(), 'passed' => ['commit' => '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708', 'check' => 'mutation-gate', 'ownScopeProofs' => 0]]))->runs()->passed();

    expect(LedgerFile::decode(LedgerFile::encode($ledger->withRuns(ScopeRuns::none()->passing($passed))))->runs()->passed())->toEqual($passed)
        ->and($plain instanceof Passed ? $plain->at() : $plain)->toEqual(NotGiven::value());
});

it('reads back a passing verdict measured against its own scope\'s coverage map as one, and one without the field as one that was not', function () use ($makeLedger, $data, $written): void {
    $ledger = $makeLedger();

    $passed = Passed::of(Revision::ref('5eeca8f0a1b2c3d4e5f60718293a4b5c6d7e8f90'), 'mutation / verdict', 0)->onOwnScopeCoverage();
    $plain = LedgerFile::decode($written([...$data(), 'passed' => ['commit' => '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708', 'check' => 'mutation-gate', 'ownScopeProofs' => 0]]))->runs()->passed();

    expect(LedgerFile::decode(LedgerFile::encode($ledger->withRuns(ScopeRuns::none()->passing($passed))))->runs()->passed())->toEqual($passed)
        ->and($plain instanceof Passed ? $plain->measuredOnOwnScope() : $plain)->toBeFalse();
});

it('reads back a passing verdict that used proofs of its own scope', function () use ($makeLedger): void {
    $ledger = $makeLedger();

    $passed = Passed::of(Revision::ref('5eeca8f0a1b2c3d4e5f60718293a4b5c6d7e8f90'), 'mutation / verdict', 3);

    expect(LedgerFile::decode(LedgerFile::encode($ledger->withRuns(ScopeRuns::none()->passing($passed))))->runs()->passed())->toEqual($passed);
});

it('reads a full ledger and joins it to another in time linear in its proofs', function () use ($run, $makeKilled, $base): void {
    $killed = $makeKilled();

    $read = static function (int $size) use ($run, $killed, $base): Closure {
        $proofs = [];

        for ($made = 1; $made <= $size; $made++) {
            $proofs[] = Proof::of(Digest::of(hash('sha256', sprintf('%d', $made))), Path::of(sprintf('src/F%d.php', $made)), Mutants::of($killed), $run('new', '2026-09-29T20:00:00Z'));
        }

        $written = LedgerFile::encode(Ledger::empty()->withProofs(Proofs::of(...$proofs))->atBase(Digest::of($base)));

        return static function () use ($written): Ledger {
            $read = LedgerFile::decode($written);

            return $read->and($read);
        };
    };

    expect($read(10)()->proofs())->toHaveCount(10)
        ->and(Growth::of(625, $read))->toBeLessThan(Growth::LINEAR);
});

it('writes a full ledger of proved kills in time linear in its proofs', function () use ($run, $makeKilledId, $base): void {
    $killedId = $makeKilledId();

    $write = static function (int $size) use ($run, $killedId, $base): Closure {
        $proofs = [];

        for ($made = 1; $made <= $size; $made++) {
            $proofs[] = Proof::held(
                Digest::of(hash('sha256', sprintf('%d', $made))),
                Path::of(sprintf('src/F%d.php', $made)),
                Mutants::none(),
                ProvedKills::of(ProvedKill::of(
                    $killedId,
                    Path::of(sprintf('src/F%d.php', $made)),
                    Line::of(1),
                    sprintf('M%d', $made),
                    TestIds::of(TestId::of(sprintf('F%dTest::kills', $made)), TestId::of('MoneyTest::adds')),
                )),
                $run('new', '2026-09-29T20:00:00Z'),
            );
        }

        $ledger = Ledger::empty()->withProofs(Proofs::of(...$proofs))->atBase(Digest::of($base));

        return static fn(): string => LedgerFile::encode($ledger);
    };

    expect(LedgerFile::decode($write(10)())->proofs())->toHaveCount(10)
        ->and(Growth::of(2500, $write))->toBeLessThan(Growth::LINEAR);
});

/** A ledger of so many proofs of kills alone, the shape that takes the most memory per byte of its text. */
function ledgerFileOfKills(int $proofs): Ledger
{
    $base = Digest::of(str_repeat('e', 64));
    $run = Run::of('github:1/1', Moment::at('2026-09-30T12:00:00Z'), $base);
    $held = [];

    for ($at = 0; $at < $proofs; $at++) {
        $unit = Path::of(sprintf('src/Unit%04d.php', $at % 200));
        $kills = [];

        for ($kill = 0; $kill < 8; $kill++) {
            $kills[] = ProvedKill::of(
                MutantId::hash($unit, 'Plus', sprintf('%d-%d', $at, $kill), $kill),
                $unit,
                Line::of(10 + $kill),
                'Plus',
                TestIds::of(
                    TestId::of(sprintf('T%03d::t%d', $at % 100, $kill)),
                    TestId::of(sprintf('T%03d::t%d', ($at + 1) % 100, $kill)),
                ),
            );
        }

        $held[] = Proof::held(Digest::sha256Of(sprintf('key %d', $at)), $unit, Mutants::none(), ProvedKills::of(...$kills), $run);
    }

    return Ledger::empty()->withProofs(Proofs::of(...$held))->atBase($base);
}

it('reads back the kill history it placed among several proofs\' records, each where the newest proof records it', function (): void {
    $ledger = ledgerFileOfKills(3);
    $history = KillHistory::none();

    foreach ($ledger->proofs() as $proof) {
        foreach ($proof->kills() as $place => $kill) {
            $history = $place % 3 === 1 ? $history->withMutant($kill->id(), Ranking::of(Kills::of(TestId::of('T001::t1'), max(1, $place)))) : $history;
        }
    }

    $read = LedgerFile::decode(LedgerFile::encode($ledger->withLearned($history)));

    expect(iterator_count($history->mutants()))->toBe(9)
        ->and($read->learned()->killers())->toEqual($history)
        ->and(Decoded::at(Gunzipped::of(LedgerFile::encode($ledger->withLearned($history))), 'killers', 'mutants'))->toBe([]);
});

it('shares among its proofs each unit, run, set of killers and line it reads', function (): void {
    $proofs = [...LedgerFile::decode(LedgerFile::encode(ledgerFileOfKills(201)))->proofs()];
    [$first, $again] = array_values(array_filter(
        $proofs,
        static fn(Proof $proof): bool => $proof->unit()->value() === $proofs[0]->unit()->value(),
    ));
    $kills = [...$first->kills()];
    $sameKills = [...$again->kills()];

    expect($again->unit())->toBe($first->unit())
        ->and($again->run())->toBe($first->run())
        ->and($sameKills[0]->location())->toBe($kills[0]->location())
        ->and($sameKills[0]->killers())->toBe($kills[0]->killers())
        ->and(count(array_unique(array_map(static fn(Proof $proof): int => spl_object_id($proof->run()), $proofs))))->toBe(1);
});

it('reads a ledger at a peak of no more than fourteen bytes of memory for each byte of its text', function (): void {
    $bytes = LedgerFile::encode(ledgerFileOfKills(2_000));
    $text = Gunzipped::of($bytes);
    $before = memory_get_usage();
    memory_reset_peak_usage();
    $read = LedgerFile::decode($bytes);

    expect(memory_get_peak_usage() - $before)->toBeLessThan(14 * strlen($text))
        ->and($read->proofs())->toHaveCount(2_000);
});

it('reads a key that reads as a number as text, dropping what is not well formed under it, and keeps the rest', function (string $section, array $entries) use ($data, $written, $makeReadBack): void {
    $readBack = $makeReadBack();

    $file = $data();
    $held = $file[$section] ?? [];
    $file[$section] = is_array($held) ? [...$held, ...$entries] : $entries;
    $read = LedgerFile::read($written($file), LedgerLimits::standard(), LedgerCodec::gzipOnly());

    expect($read instanceof Ledger ? LedgerFile::encode($read) : $read)->toBe(LedgerFile::encode($readBack));
})->with([
    'a proof' => ['proofs', ['12' => ['unit' => 'src/Money.php']]],
    'a timing' => ['timings', ['7' => ['seconds' => 'long']]],
]);

it('writes what it learned of each analyser in its own section, and reads it back', function () use ($makeLedger, $makeReadBack): void {
    $ledger = $makeLedger();
    $readBack = $makeReadBack();

    $analysers = AnalyserHistories::none()->with(AnalyserHistory::of('mago')
        ->withRate(RejectionRate::of('PlusToMinus', 50, 7))
        ->withTime(CheckTime::of(50, Seconds::of(4.5))));
    $file = Gunzipped::of(LedgerFile::encode($ledger->withLearned($analysers)));
    $data = json_decode($file, associative: true);

    expect(is_array($data) ? $data['analysers'] : [])->toBe([
        'mago' => ['checks' => 50, 'seconds' => 4.5, 'mutators' => ['PlusToMinus' => [50, 7]]],
    ])
        ->and(LedgerFile::decode(LedgerFile::encode($ledger->withLearned($analysers))))->toEqual($readBack->withLearned($analysers));
});

it('writes what each mutator\'s newest mutants came to in its own section, and reads it back', function () use ($makeLedger, $makeReadBack): void {
    $ledger = $makeLedger();
    $readBack = $makeReadBack();

    $survival = Survival::none()->with(Name::of('pest'), PruningCases::window('PlusToMinus', '01', 'abc'));
    $file = Gunzipped::of(LedgerFile::encode($ledger->withLearned($survival)));
    $data = json_decode($file, associative: true);

    expect(is_array($data) ? $data['survival'] : [])->toBe(['pest' => ['PlusToMinus' => ['outcomes' => '01', 'last' => 'abc']]])
        ->and(json_decode(Gunzipped::of(LedgerFile::encode($ledger)), associative: true))->not->toHaveKey('survival')
        ->and(LedgerFile::decode(LedgerFile::encode($ledger->withLearned($survival))))->toEqual($readBack->withLearned($survival));
});

it('writes what each mutator\'s mutants cost and found in its own section, reads it back, and reads a ledger without it as tallying nothing', function () use ($makeLedger, $makeReadBack): void {
    $ledger = $makeLedger();
    $readBack = $makeReadBack();
    $tallies = Tallies::holding(Tallies::of('pest', 'PlusToMinus', 4, 3, 1, 0, 2.5));
    $data = json_decode(Gunzipped::of(LedgerFile::encode($ledger->withLearned($tallies))), associative: true);

    expect(is_array($data) ? $data['tally'] : [])->toBe(['pest' => ['PlusToMinus' => ['mutants' => 4, 'killed' => 3, 'survived' => 1, 'ignored' => 0, 'seconds' => 2.5]]])
        ->and(json_decode(Gunzipped::of(LedgerFile::encode($ledger)), associative: true))->not->toHaveKey('tally')
        ->and(LedgerFile::decode(LedgerFile::encode($ledger->withLearned($tallies))))->toEqual($readBack->withLearned($tallies))
        ->and(LedgerFile::decode(LedgerFile::encode($ledger)))->toEqual($readBack)
        ->and(LedgerFile::decode(LedgerFile::encode($ledger))->learned()->tallies())->toEqual(MutatorTallies::none());
});

it('reads a ledger whose analysers section is not well formed as having learned nothing of them, and keeps the rest', function () use ($data, $written, $makeReadBack): void {
    $readBack = $makeReadBack();

    $file = $data();
    $file['analysers'] = ['mago' => 'fast'];

    expect(LedgerFile::decode($written($file)))->toEqual($readBack);
});

it('writes the holding tests that run a held unit as indices into its tests, and reads them back', function () use ($run, $base): void {
    $judging = TestIds::of(TestId::of('HeldTest::doubles'), TestId::of('HeldTest::halves'));
    $held = Proof::of(Digest::of(str_repeat('c', 64)), Path::of('src/Held.php'), Mutants::none(), $run('github:3/1', '2026-09-29T22:00:00Z'))
        ->judgedBy($judging);
    $ledger = Ledger::empty()->withProof($held)->atBase(Digest::of($base));
    $json = Gunzipped::of(LedgerFile::encode($ledger));
    $text = $json;
    $read = LedgerFile::decode(LedgerFile::encode($ledger))->proofs()->proofFor(Digest::of(str_repeat('c', 64)));

    expect(Decoded::at($text, 'tests'))->toBe(['HeldTest' => ['doubles', 'halves']])
        ->and(Decoded::at($text, 'proofs', str_repeat('c', 64), 'judging'))->toBe([0, 1])
        ->and($read instanceof Proof ? $read->judging() : TestIds::none())->toEqual($judging);
});

it('drops a held unit\'s proof whose judging tests point past the ledger\'s tests', function () use ($run, $base, $written): void {
    $held = Proof::of(Digest::of(str_repeat('c', 64)), Path::of('src/Held.php'), Mutants::none(), $run('github:3/1', '2026-09-29T22:00:00Z'))
        ->judgedBy(TestIds::of(TestId::of('HeldTest::doubles')));
    $json = Gunzipped::of(LedgerFile::encode(Ledger::empty()->withProof($held)->atBase(Digest::of($base))));
    $file = json_decode($json, associative: true);
    $spoilt = is_array($file) ? array_replace($file, ['tests' => []]) : [];

    expect(count(LedgerFile::decode($written($spoilt))->proofs()))->toBe(0);
});

it('writes the matrix of a proof whose run recorded every killer, and reads one without it as first killers', function () use ($run, $base): void {
    $key = str_repeat('c', 64);
    $full = Proof::of(Digest::of($key), Path::of('src/Money.php'), Mutants::none(), $run('github:3/1', '2026-09-29T22:00:00Z')->recording(MatrixKind::Full));
    $first = Proof::of(Digest::of($key), Path::of('src/Money.php'), Mutants::none(), $run('github:3/1', '2026-09-29T22:00:00Z'));
    $text = (static fn(Proof $proof): string => Gunzipped::of(LedgerFile::encode(Ledger::empty()->withProof($proof)->atBase(Digest::of($base)))));
    $read = static fn(Proof $proof): Proof|Unproved => LedgerFile::decode(LedgerFile::encode(Ledger::empty()->withProof($proof)->atBase(Digest::of($base))))->proofs()->proofFor(Digest::of($key));
    $fullRead = $read($full);
    $firstRead = $read($first);

    expect(Decoded::at($text($full), 'proofs', $key, 'matrix'))->toBe('full')
        ->and(Decoded::at($text($first), 'proofs', $key, 'unit'))->toBe('src/Money.php')
        ->and(Decoded::at($text($first), 'proofs', $key, 'matrix'))->toBeNull()
        ->and($fullRead instanceof Proof ? $fullRead->run()->matrix() : $fullRead)->toBe(MatrixKind::Full)
        ->and($firstRead instanceof Proof ? $firstRead->run()->matrix() : $firstRead)->toBe(MatrixKind::FirstKiller);
});

it('writes the kind of a proof whose run made mutants with the security mutators alone, or had one suite judge them, and reads it back', function () use ($run, $base): void {
    $key = str_repeat('c', 64);
    $kind = RunProfile::standard()->securityOnly()->inSuite(SuiteName::of('unit'));
    $narrowed = Proof::of(Digest::of($key), Path::of('src/Money.php'), Mutants::none(), $run('github:3/1', '2026-09-29T22:00:00Z')->profiled($kind));
    $bytes = LedgerFile::encode(Ledger::empty()->withProof($narrowed)->atBase(Digest::of($base)));
    $read = LedgerFile::decode($bytes)->proofs()->proofFor(Digest::of($key));

    expect(Decoded::at(Gunzipped::of($bytes), 'proofs', $key, 'security'))->toBeTrue()
        ->and(Decoded::at(Gunzipped::of($bytes), 'proofs', $key, 'suite'))->toBe('unit')
        ->and($read instanceof Proof ? $read->run()->profile() : $read)->toEqual($kind);
});

it('reads back the newest commit whose run judged every unit, with its tree and parents, of every kind of run', function (RunProfile $kind) use ($makeLedger): void {
    $ledger = $makeLedger();

    $merge = JudgedCommits::of(
        '5eeca8f0a1b2c3d4e5f60718293a4b5c6d7e8f90',
        '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708',
        '89abcdef0123456789abcdef0123456789abcdef',
    );
    $last = LastRun::of($merge, 'mutation / verdict', $kind);
    $root = LastRun::of(JudgedCommits::of('5eeca8f0a1b2c3d4e5f60718293a4b5c6d7e8f90'), 'mutation / verdict', $kind);
    $read = static fn(LastRun $run): LastRun|CannotTell => LedgerFile::decode(LedgerFile::encode($ledger->withRuns(ScopeRuns::none()->lastRunAt($run))))->runs()->lastRun();

    expect($read($last))->toEqual($last)
        ->and($read($root))->toEqual($root)
        ->and(LedgerFile::decode(LedgerFile::encode($ledger))->runs()->lastRun())->toBeInstanceOf(CannotTell::class);
})->with([
    'first killers, every mutator, every test' => [fn(): RunProfile => RunProfile::standard()],
    'every killer, the security sets, one suite' => [fn(): RunProfile => RunProfile::standard()->recording(MatrixKind::Full)->securityOnly()->inSuite(SuiteName::of('unit'))],
]);

$lastRunCommit = '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708';
$lastRunWhole = ['commit' => $lastRunCommit, 'tree' => 'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee', 'parents' => ['aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'], 'check' => 'mutation-gate', 'kind' => []];

it('reads a last run that is not well formed as none, and keeps the rest', function (array|int|string $lastRun) use ($data, $written, $makeReadBack): void {
    $readBack = $makeReadBack();

    $read = LedgerFile::decode($written([...$data(), 'lastRun' => $lastRun]));

    expect($read->runs()->lastRun())->toBeInstanceOf(CannotTell::class)
        ->and($read->proofs())->toEqual($readBack->proofs());
})->with([
    'a bare commit' => [$lastRunCommit],
    'a commit that is not its full id' => [[...$lastRunWhole, 'commit' => '206b4e0']],
    'a commit git would read as an option' => [[...$lastRunWhole, 'commit' => '--output=/tmp/x']],
    'no tree' => [fn(): array => array_diff_key($lastRunWhole, ['tree' => true])],
    'a tree that is not its full id' => [[...$lastRunWhole, 'tree' => 'eeee']],
    'no parents' => [fn(): array => array_diff_key($lastRunWhole, ['parents' => true])],
    'a parent that is not its full id' => [[...$lastRunWhole, 'parents' => ['--all']]],
    'parents that are not a list' => [[...$lastRunWhole, 'parents' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa']],
    'a check that is not text' => [[...$lastRunWhole, 'check' => null]],
    'no kind' => [fn(): array => array_diff_key($lastRunWhole, ['kind' => true])],
    'a matrix it does not know' => [[...$lastRunWhole, 'kind' => ['matrix' => 'some']]],
    'security that is not true' => [[...$lastRunWhole, 'kind' => ['security' => false]]],
    'an empty suite' => [[...$lastRunWhole, 'kind' => ['suite' => '']]],
]);

it('reads a last run that is well formed', function () use ($data, $written): void {
    $read = LedgerFile::decode($written([...$data(), 'lastRun' => [
        'commit' => '206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708',
        'tree' => str_repeat('e', 40),
        'parents' => [str_repeat('a', 40), str_repeat('b', 40)],
        'check' => 'mutation-gate',
        'kind' => [],
    ]]))->runs()->lastRun();

    expect($read instanceof LastRun ? [
        $read->judged()->commit()->name(),
        $read->judged()->tree()->id(),
        array_map(static fn(Revision $parent): string => $parent->name(), [...$read->judged()->parents()]),
    ] : $read)->toBe(['206b4e0c1f2a3b4c5d6e7f8091a2b3c4d5e6f708', str_repeat('e', 40), [str_repeat('a', 40), str_repeat('b', 40)]]);
});

it('writes what the learned limits are read from in their own sections, oldest first, and reads them back', function () use ($makeLedger, $makeReadBack): void {
    $limits = LimitHistory::none()
        ->afterKills(Multiple::of(1.5), Multiple::of(2.25))
        ->afterRuns(ShardsAtOnce::of(4), ShardsAtOnce::of(6));
    $data = json_decode(Gunzipped::of(LedgerFile::encode($makeLedger()->withLearned($limits))), associative: true);

    expect(is_array($data) ? [$data['format'], $data['kills'], $data['concurrency']] : [])->toBe([5, [1.5, 2.25], [4, 6]])
        ->and(json_decode(Gunzipped::of(LedgerFile::encode($makeLedger())), associative: true))
        ->not->toHaveKeys(['kills', 'concurrency'])
        ->and(LedgerFile::decode(LedgerFile::encode($makeLedger()->withLearned($limits))))
        ->toEqual($makeReadBack()->withLearned($limits));
});

it('writes what each job measured of its own time in its own section, oldest first, and reads it back, dropping what is not a job', function () use ($makeLedger, $makeReadBack, $data, $written): void {
    $limits = LimitHistory::none()->afterJobs(
        JobTimes::of('p', Seconds::of(50.0), Seconds::of(9.0), 0.7),
        JobTimes::of('q', NotGiven::value(), Seconds::of(4.0), NotGiven::value()),
        JobTimes::of('', Seconds::of(50.0), NotGiven::value(), NotGiven::value()),
    );
    $encoded = json_decode(Gunzipped::of(LedgerFile::encode($makeLedger()->withLearned($limits))), associative: true);
    $file = $data();
    $file['jobTimes'] = [['platform' => 'p', 'setup' => 50.0], 'fast', ['setup' => 'soon'], ['platform' => 'q', 'windDown' => 2]];

    expect(is_array($encoded) ? $encoded['jobTimes'] : [])->toBe([
        ['platform' => 'p', 'setup' => 50.0, 'windDown' => 9.0, 'passTwo' => 0.7],
        ['platform' => 'q', 'windDown' => 4.0],
    ])
        ->and(LedgerFile::decode(LedgerFile::encode($makeLedger()->withLearned($limits))))
        ->toEqual($makeReadBack()->withLearned($limits))
        ->and(LedgerFile::decode($written($file))->learned()->limits())->toEqual(LimitHistory::none()->afterJobs(
            JobTimes::of('p', Seconds::of(50.0), NotGiven::value(), NotGiven::value()),
            JobTimes::of('q', NotGiven::value(), Seconds::of(2.0), NotGiven::value()),
        ));
});

it('reads a format 4 ledger written before the learned limits as having learned none of them, its proofs and kill history intact', function () use ($formatFour, $written, $makeReadBack): void {
    $file = $formatFour();
    unset($file['kills'], $file['concurrency']);
    $read = LedgerFile::decode($written($file));

    expect($read)->toEqual($makeReadBack())
        ->and($read->proofs())->toEqual($makeReadBack()->proofs())
        ->and($read->proofs())->not->toHaveCount(0)
        ->and($read->learned()->limits())->toEqual(LimitHistory::none())
        ->and($read->learned()->limits()->multiple(LearnedBounds::standard()))->toBeInstanceOf(NotGiven::class);
});

it('keeps each positive number of the learned limits\' sections, and drops anything else', function () use ($data, $written, $makeReadBack): void {
    $file = $data();
    $file['kills'] = [2, 'fast', -1, 3.5, null, 0];
    $file['concurrency'] = [3, 2.5, 'four', 0, 5];

    expect(LedgerFile::decode($written($file))->learned()->limits())->toEqual(
        LimitHistory::none()
            ->afterKills(Multiple::of(2.0), Multiple::of(3.5))
            ->afterRuns(ShardsAtOnce::of(3), ShardsAtOnce::of(5)),
    )
        ->and(LedgerFile::decode($written([...$data(), 'kills' => 'many', 'concurrency' => ['runs' => 3]]))->learned()->limits())
        ->toEqual(LimitHistory::none())
        ->and(LedgerFile::decode($written([...$data(), 'kills' => 'many']))->proofs())->toEqual($makeReadBack()->proofs());
});

it('writes which mutant of each file subsumes which in its own section, only where it learned any, and reads it back', function () use ($makeLedger, $makeReadBack): void {
    $by = Subsumed::killed(Subsumed::diff('a', 'b'), 'T1');
    $of = Subsumed::killed(Subsumed::diff('a', 'c'), 'T1', 'T2');
    $learned = Subsumption::learned($by, $of);
    $data = json_decode(Gunzipped::of(LedgerFile::encode($makeLedger()->withLearned($learned))), associative: true);

    expect(is_array($data) ? $data['subsumption'] : [])->toBe(['src/Money.php' => [$of->id()->value() => $by->id()->value()]])
        ->and(json_decode(Gunzipped::of(LedgerFile::encode($makeLedger())), associative: true))->not->toHaveKey('subsumption')
        ->and(LedgerFile::decode(LedgerFile::encode($makeLedger()->withLearned($learned))))
        ->toEqual($makeReadBack()->withLearned($learned));
});

it('keeps each well-formed pair of the subsumption section, and drops anything else', function () use ($data, $written): void {
    $by = Subsumed::killed(Subsumed::diff('a', 'b'), 'T1');
    $of = Subsumed::killed(Subsumed::diff('a', 'c'), 'T1', 'T2');
    $file = [...$data(), 'subsumption' => [
        'src/Money.php' => [$of->id()->value() => $by->id()->value(), 'short' => $by->id()->value(), $by->id()->value() => 'x', 'n' => 3],
        'src/Tax.php' => 'none',
    ]];

    expect(LedgerFile::decode($written($file))->learned()->subsumption())->toEqual(Subsumption::learned($by, $of))
        ->and(LedgerFile::decode($written([...$data(), 'subsumption' => 'none']))->learned()->subsumption())
        ->toEqual(Subsumption::none());
});

it('writes the passes that record their inputs in their own section, the newest first, at most ten, and reads them back', function () use ($makeLedger, $data, $written): void {
    $pass = static fn(int $at): Passed => Passed::of(Revision::ref(str_repeat(dechex($at % 16), 40)), 'mutation / verdict', 0)
        ->passedAt(Moment::at(sprintf('2026-11-%02dT12:00:00Z', $at)))
        ->judgedIn(JudgingRun::of(Digest::sha256Of(sprintf('inputs %d', $at)), '', whole: false));
    $runs = ScopeRuns::none();

    foreach (range(1, 12) as $at) {
        $runs = $runs->passing($pass($at));
    }

    $read = LedgerFile::decode(LedgerFile::encode($makeLedger()->withRuns($runs)))->runs();
    $spoilt = LedgerFile::decode($written([...$data(), 'reusable' => [['commit' => 'no commit'], PassedRecord::of($pass(3))]]))->runs();

    expect(array_map(static fn(Passed $passed): Instant|NotGiven => $passed->at(), [...$read->reusable()]))
        ->toEqual(array_map(static fn(int $at): Instant|NotGiven => $pass($at)->at(), range(12, 3, -1)))
        ->and($read->passed())->toEqual($pass(12))
        ->and([...$spoilt->reusable()])->toEqual([$pass(3)])
        ->and(LedgerFile::decode($written([...$data(), 'reusable' => 'none']))->runs()->reusable()->count())->toBe(0);
});

it('writes the records of units that did not run to the end apart from its proofs, and reads them back as it reads a proof', function () use ($makeLedger, $makeReadBack): void {
    $ledger = $makeLedger();
    $proof = [...$ledger->proofs()][0];
    $unfinished = Proof::of(Digest::of(str_repeat('e', 64)), $proof->unit(), $proof->reported(), $proof->run())
        ->withInputs($proof->inputs());
    $readBack = LedgerFile::decode(LedgerFile::encode($ledger->withProven($ledger->proven()->withUnfinished($unfinished, NativeIds::none()))));
    $records = [...$readBack->proven()->unfinished()];

    expect($readBack->proofs())->toEqual($makeReadBack()->proofs())
        ->and(array_map(static fn(Proof $record): string => $record->key()->value(), $records))->toBe([str_repeat('e', 64)])
        ->and($records[0]->unit()->value())->toBe('src/Money.php')
        ->and($records[0]->kills())->toEqual([...$makeReadBack()->proofs()][0]->kills())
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
