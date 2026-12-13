<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Proof;

use function array_flip;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;

use Closure;
use Generator;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\Format\JsonText;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\ProvedKill;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;

use function sprintf;

/**
 * A ledger as the JSON text of its file ({@see LedgerFile}), written a
 * section at a time and its proofs one at a time, so that writing holds the
 * text and no more than one proof's record beside the ledger.
 *
 * @internal the shape of the ledger file
 *
 * @phpstan-import-type TimingRecord from LedgerFile
 */
final readonly class LedgerJson
{
    /**
     * The JSON text of what a ledger keeps under this retention, before it is gzipped; written a section at a
     * time, and its proofs one at a time, so that no more than one proof's record is held beside the text.
     */
    public static function text(Ledger $ledger, LedgerRetention $retention, bool $unfinished = true): string
    {
        return JsonText::object(self::sections($ledger, $retention, $unfinished));
    }

    /**
     * Each section of a ledger's file, as JSON text, in the order the file holds them.
     *
     * @return Generator<string, string>
     */
    private static function sections(Ledger $ledger, LedgerRetention $retention, bool $unfinished): Generator
    {
        $kept = $retention->proofsOf($ledger);
        $records = $unfinished ? [...$ledger->proven()->unfinished()] : [];
        $written = [...$kept, ...$records];
        $killers = $retention->killersOf($ledger);
        $mutators = self::namesOf($written, static fn(Mutant|ProvedKill $killed): array => [$killed->mutator()]);
        $tests = TestsTable::of(
            ...self::namesOf($written, static fn(Mutant|ProvedKill $killed): array => self::idsOf($killed->killers())),
            ...KillersRecord::testsOf($killers),
            ...self::judgingOf($written),
        );
        $testIndex = $tests->indices();
        $bases = array_map(static fn(Digest $base): string => $base->value(), [...$retention->basesOf($ledger)]);
        $inputs = InputsTable::of(...$written);
        $timings = self::timings($ledger->timings());
        $shared = ProofsShared::of(array_flip($mutators), $testIndex, $inputs, array_flip($bases));
        $proofs = self::proofsWritten($kept, $shared);

        yield 'format' => sprintf('%d', LedgerFile::FORMAT);
        yield LedgerFile::BASES => JsonText::compact($bases);
        yield LedgerFile::MUTATORS => JsonText::compact($mutators);
        yield LedgerFile::TESTS => JsonText::object($tests->written());
        yield InputsTable::SECTION => JsonText::compact($inputs->written());
        yield LedgerFile::PROOFS => JsonText::object($proofs);

        if ($records !== []) {
            yield LedgerFile::UNFINISHED => JsonText::object(self::proofsWritten($records, $shared));
            yield LedgerFile::UNFINISHED_NATIVES => JsonText::object(self::nativesWritten($records, $ledger->proven()));
            yield LedgerFile::UNFINISHED_LEFT => JsonText::object(self::leftWritten($records, $ledger->proven()));
        }

        yield 'timings' => $timings === [] ? JsonText::object([]) : JsonText::compact($timings);
        yield KillersRecord::SECTION => JsonText::compact(
            KillersRecord::placing($killers, $testIndex, self::placesOf($kept)),
        );

        yield from self::learned($ledger, $retention);
        yield from self::ran($ledger, $retention);
    }

    /**
     * The sections of what the ledger learned, each where it holds any.
     *
     * @return Generator<string, string>
     */
    private static function learned(Ledger $ledger, LedgerRetention $retention): Generator
    {
        $analysers = AnalysersRecord::of($ledger->learned()->analysers());
        $survival = SurvivalRecord::of($ledger->learned()->survival());
        $tally = TallyRecord::of($ledger->learned()->tallies());
        $subsumption = SubsumptionRecord::of($ledger->learned()->subsumption());

        if ($analysers !== []) {
            yield AnalysersRecord::SECTION => JsonText::compact($analysers);
        }

        if ($survival !== []) {
            yield SurvivalRecord::SECTION => JsonText::compact($survival);
        }

        if ($tally !== []) {
            yield TallyRecord::SECTION => JsonText::compact($tally);
        }

        foreach (LimitsRecord::of($retention->limitsOf($ledger)) as $section => $items) {
            yield $section => JsonText::compact($items);
        }

        if ($subsumption !== []) {
            yield SubsumptionRecord::SECTION => JsonText::compact($subsumption);
        }
    }

    /**
     * The sections of the runs the ledger holds, each where it holds one.
     *
     * @return Generator<string, string>
     */
    private static function ran(Ledger $ledger, LedgerRetention $retention): Generator
    {
        $passed = $ledger->runs()->passed();
        $reusable = $retention->reusableOf($ledger);
        $lastRun = $ledger->runs()->lastRun();
        $judged = $ledger->runs()->judged();

        if ($passed instanceof Passed) {
            yield LedgerFile::PASSED => JsonText::compact(PassedRecord::of($passed));
        }

        if ($reusable->count() > 0) {
            yield LedgerFile::REUSABLE => JsonText::compact(array_map(PassedRecord::of(...), [...$reusable]));
        }

        if ($lastRun instanceof LastRun) {
            yield LastRunRecord::SECTION => JsonText::compact(LastRunRecord::of($lastRun));
        }

        if ($judged instanceof Judged) {
            yield JudgedRecord::SECTION => JsonText::compact(JudgedRecord::of($judged));
        }
    }

    /**
     * How many of its unit's mutants each record does not hold, by its key.
     *
     * @param  list<Proof>               $records
     * @return Generator<string, string>
     */
    private static function leftWritten(array $records, Proven $proven): Generator
    {
        foreach ($records as $record) {
            yield $record->key()->value() => sprintf('%d', $proven->leftOf($record->key())->count());
        }
    }

    /**
     * Each record's mutants' native ids, by its key.
     *
     * @param  list<Proof>               $records
     * @return Generator<string, string>
     */
    private static function nativesWritten(array $records, Proven $proven): Generator
    {
        foreach ($records as $record) {
            yield $record->key()->value() => JsonText::compact([...$proven->nativesOf($record->key())]);
        }
    }

    /**
     * Each kept proof's record, as JSON text, by its key.
     *
     * @param  list<Proof>               $kept
     * @return Generator<string, string>
     */
    private static function proofsWritten(array $kept, ProofsShared $shared): Generator
    {
        foreach ($kept as $proof) {
            yield $proof->key()->value() => JsonText::compact(ProofRecord::of($proof, $shared));
        }
    }

    /**
     * Where the kept proofs first record each mutant: the proof's index among them, and the mutant's among its
     * records, which hold its reported mutants and then its kills.
     *
     * @param  list<Proof>                    $kept
     * @return array<string, array{int, int}>
     */
    private static function placesOf(array $kept): array
    {
        $places = [];

        foreach ($kept as $index => $proof) {
            $place = 0;

            foreach ([...$proof->reported(), ...$proof->kills()] as $mutant) {
                $places[$mutant->id()->value()] ??= [$index, $place];
                $place++;
            }
        }

        return $places;
    }

    /**
     * What the killed mutants of these proofs name, each once, in the order
     * they first name it: their mutators, or the tests that killed them.
     *
     * @param  list<Proof>                              $proofs
     * @param  Closure(Mutant|ProvedKill): list<string> $named
     * @return list<string>
     */
    private static function namesOf(array $proofs, Closure $named): array
    {
        $names = [];

        foreach ($proofs as $proof) {
            $names[] = self::killedNamesIn($proof, $named);
        }

        return array_values(array_unique(array_merge(...$names)));
    }

    /**
     * What the killed mutants of one proof name, reported or proved.
     *
     * @param  Closure(Mutant|ProvedKill): list<string> $named
     * @return list<string>
     */
    private static function killedNamesIn(Proof $proof, Closure $named): array
    {
        $names = [];

        foreach ($proof->reported() as $mutant) {
            $names[] = $mutant->status() === MutantStatus::Killed ? $named($mutant) : [];
        }

        foreach ($proof->kills() as $kill) {
            $names[] = $named($kill);
        }

        return array_merge(...$names);
    }

    /**
     * The holding tests every kept proof of a held unit names, each once.
     *
     * @param  list<Proof>  $kept
     * @return list<string>
     */
    private static function judgingOf(array $kept): array
    {
        $tests = [];

        foreach ($kept as $proof) {
            $tests = [...$tests, ...self::idsOf($proof->judging())];
        }

        return $tests;
    }

    /** @return list<string> */
    private static function idsOf(TestIds $tests): array
    {
        return array_map(static fn(TestId $test): string => $test->value(), [...$tests]);
    }


    /** @return array<string, TimingRecord> */
    private static function timings(Timings $timings): array
    {
        $written = [];

        foreach ($timings as $timing) {
            $written[$timing->unit()->value()] = [
                LedgerFile::SECONDS => $timing->seconds()->toTheMillisecond(),
                LedgerFile::RUNNER => $timing->runner(),
                LedgerFile::AT => $timing->at()->value(),
                ...$timing->gate()->isRecorded() ? [LedgerFile::GATE => $timing->gate()->value()] : [],
                LedgerFile::WHOLE => true,
            ];
        }

        return $written;
    }
}
