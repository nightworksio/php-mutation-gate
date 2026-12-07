<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Http\PublicLedger;
use NightWorksIO\MutationGate\Cli\Flow\Ledgers;
use NightWorksIO\MutationGate\Cli\Flow\Standing;
use NightWorksIO\MutationGate\Core\Change\CannotTell;
use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\Ci\RunOn;
use NightWorksIO\MutationGate\Core\Config\Absent;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Format\Gzip;
use NightWorksIO\MutationGate\Core\Format\JsonText;
use NightWorksIO\MutationGate\Core\Matrix\MatrixKind;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Order\Enclosing;
use NightWorksIO\MutationGate\Core\Order\KillHistory;
use NightWorksIO\MutationGate\Core\Order\Kills;
use NightWorksIO\MutationGate\Core\Order\Ranking;
use NightWorksIO\MutationGate\Core\Plan\OwnOnly;
use NightWorksIO\MutationGate\Core\Proof\Digests;
use NightWorksIO\MutationGate\Core\Proof\Inputs;
use NightWorksIO\MutationGate\Core\Proof\Keys;
use NightWorksIO\MutationGate\Core\Proof\Ledger;
use NightWorksIO\MutationGate\Core\Proof\LedgerFile;
use NightWorksIO\MutationGate\Core\Proof\NeverProved;
use NightWorksIO\MutationGate\Core\Proof\Passed;
use NightWorksIO\MutationGate\Core\Proof\Proof;
use NightWorksIO\MutationGate\Core\Proof\Proofs;
use NightWorksIO\MutationGate\Core\Proof\Proven;
use NightWorksIO\MutationGate\Core\Proof\ReadsOnly;
use NightWorksIO\MutationGate\Core\Proof\Run;
use NightWorksIO\MutationGate\Core\Proof\RunProfile;
use NightWorksIO\MutationGate\Core\Proof\Scope;
use NightWorksIO\MutationGate\Core\Proof\ScopeRuns;
use NightWorksIO\MutationGate\Core\Proof\Scopes;
use NightWorksIO\MutationGate\Core\Proof\TakenProofs;
use NightWorksIO\MutationGate\Core\Proof\Timing;
use NightWorksIO\MutationGate\Core\Proof\Timings;
use NightWorksIO\MutationGate\Core\Proof\Undigested;
use NightWorksIO\MutationGate\Core\Proof\Unreadable;
use NightWorksIO\MutationGate\Core\Proof\UnreadReason;
use NightWorksIO\MutationGate\Core\Proof\Writing;
use NightWorksIO\MutationGate\Core\Reach\Packages;
use NightWorksIO\MutationGate\Core\Reach\Reach;
use NightWorksIO\MutationGate\Core\Test\SuiteName;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Tree\Trees;
use NightWorksIO\MutationGate\Core\Unit\Unit;
use NightWorksIO\MutationGate\Core\Unit\Units;
use NightWorksIO\MutationGate\Core\Verdict\UnitResult;
use NightWorksIO\MutationGate\Core\Verdict\Warning;
use NightWorksIO\MutationGate\Core\Verdict\Warnings;
use NightWorksIO\MutationGate\Port\ProofStore;
use NightWorksIO\MutationGate\Tests\Fakes\CiPlanFake;
use NightWorksIO\MutationGate\Tests\Fakes\ProofStoreFake;
use NightWorksIO\MutationGate\Tests\Fakes\RepositoryFake;
use NightWorksIO\MutationGate\Tests\Support\Decoded;
use NightWorksIO\MutationGate\Tests\Support\Gunzipped;
use NightWorksIO\MutationGate\Tests\Support\Moment;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

afterEach(function (): void {
    Scratch::sweep();
});

/** A proof of its unit's source as {@see sourcesNow()} reads it. */
function ofItsSource(Proof $proof): Proof
{
    return $proof->withInputs(Inputs::of(Digest::sha256Of($proof->unit()->value()), Digest::sha256Of('mutation')));
}

/** The digests of a run that reads each of these units' source as {@see ofItsSource()} records it. */
function sourcesNow(string ...$units): Digests
{
    $digests = Digests::of(Digest::sha256Of('mutation'));

    foreach ($units as $unit) {
        $digests = $digests->withSource(Path::of($unit), Digest::sha256Of($unit));
    }

    return $digests;
}

/** A ledger with a proof of a unit under a key, at a base, a timing of it, and a passed commit. */
$ledger = static function (string $unit, string $key, string $base, string $passed): Ledger {
    $at = Moment::at('2026-09-30T10:00:00Z');
    $run = Run::of('local', $at, Digest::sha256Of($base));

    return Ledger::empty()
        ->withProof(ofItsSource(Proof::of(Digest::of($key), Path::of($unit), Mutants::none(), $run)))
        ->withTimings(Timings::of(Timing::of(Path::of($unit), Seconds::of(2.0), 'fake', $at)))
        ->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref($passed), 'check', 0)));
};

/** The default branch's ledger and a pull request's, in a store. */
$store = static function () use ($ledger): ProofStoreFake {
    $store = new ProofStoreFake();
    $store->write(Scope::branch('main'), $ledger('src/A.php', 'a', 'now', 'main-passed'));
    $store->write(Scope::pullRequest(7), $ledger('src/B.php', 'b', 'now', 'pr-passed'));

    return $store;
};

/** The ledgers a run on this ref reads from a store, where main is the default branch. */
function ledgersOn(RunOn $run, Writing $writing, ProofStore $store, TakenProofs $taken = TakenProofs::Every): Ledgers
{
    $standing = Standing::of(
        new CiPlanFake($run),
        RepositoryFake::onMain(Revision::ref('head')),
        Absent::setting(),
    );

    return $standing instanceof Standing
        ? Ledgers::read($store, $standing, $writing, $taken)
        : throw new RuntimeException($standing->why());
}

$read = static fn(RunOn $run, Writing $writing = Writing::Auto): Ledgers => ledgersOn($run, $writing, $store());

it('reads and writes the default branch\'s ledger alone on the default branch', function () use ($read, $ledger): void {
    $ledgers = $read(RunOn::at(Scope::branch('main'), Scope::branch('main')));

    expect($ledgers->defaultBranch())->toEqual($ledger('src/A.php', 'a', 'now', 'main-passed'))
        ->and($ledgers->own())->toEqual(Ledger::empty())
        ->and($ledgers->written())->toEqual($ledger('src/A.php', 'a', 'now', 'main-passed'))
        ->and($ledgers->access()->reads())->toEqual(Scopes::of(Scope::branch('main')))
        ->and($ledgers->access()->writes())->toEqual(Scope::branch('main'))
        ->and($ledgers->lastPassed())->toEqual(Passed::of(Revision::ref('main-passed'), 'check', 0));
});

it('reads its own scope beside the default branch\'s, and writes its own', function () use ($read, $ledger): void {
    $ledgers = $read(RunOn::at(Scope::pullRequest(7), Scope::branch('main')));
    $timings = $ledgers->timings();

    expect($ledgers->defaultBranch())->toEqual($ledger('src/A.php', 'a', 'now', 'main-passed'))
        ->and($ledgers->own())->toEqual($ledger('src/B.php', 'b', 'now', 'pr-passed'))
        ->and($ledgers->written())->toEqual($ledger('src/B.php', 'b', 'now', 'pr-passed'))
        ->and($ledgers->access()->writes())->toEqual(Scope::pullRequest(7))
        ->and($timings->secondsFor(Path::of('src/A.php')))->toEqual(Seconds::of(2.0))
        ->and($timings->secondsFor(Path::of('src/B.php')))->toEqual(Seconds::of(2.0))
        ->and($timings)->toHaveCount(2)
        ->and($ledgers->lastPassed())->toEqual(Passed::of(Revision::ref('pr-passed'), 'check', 0));
});

it('says why for each ledger the store could not read, and judges without it', function (): void {
    $unread = Unreadable::because(UnreadReason::TimedOut, 'https://ledgers.example.com', 'no answer came in time');
    $ledgers = ledgersOn(
        RunOn::at(Scope::pullRequest(7), Scope::branch('main')),
        Writing::Auto,
        ProofStoreFake::unreadable($unread),
    );

    expect($ledgers->unread())->toEqual(Warnings::of(Warning::that($unread->why()), Warning::that($unread->why())))
        ->and($ledgers->defaultBranch())->toEqual(Ledger::empty())
        ->and($ledgers->own())->toEqual(Ledger::empty());
});

it('says nothing was unread where the store read every ledger', function () use ($read): void {
    expect($read(RunOn::at(Scope::pullRequest(7), Scope::branch('main')))->unread())->toEqual(Warnings::none());
});

it('reads the default branch\'s ledger alone through a store that reads no other, and says why it could not', function (): void {
    $sent = [];
    $client = new MockHttpClient(static function (string $method, string $url) use (&$sent): MockResponse {
        $sent[] = $url;

        return new MockResponse('not a ledger');
    });
    $store = PublicLedger::at($client, 'https://ledgers.example.com', 'mutation-gate')->onlyReading(Scope::branch('main'));
    $ledgers = ledgersOn(RunOn::at(Scope::pullRequest(7), Scope::branch('main')), Writing::Auto, $store);

    expect($sent)->toBe(['https://ledgers.example.com/mutation-gate/refs/heads/main/ledger.json.gz'])
        ->and($ledgers->unread())->toHaveCount(1)
        ->and([...$ledgers->unread()][0]->text())->toBe(
            'The ledger is unreadable from https://ledgers.example.com/mutation-gate/refs/heads/main/ledger.json.gz: '
            . 'The ledger is not a whole gzip stream. The run judges without it.',
        );
});

it('writes nothing where proofs.write says never', function () use ($read): void {
    expect($read(RunOn::at(Scope::pullRequest(7), Scope::branch('main')), Writing::Never)->access()->writes())
        ->toBeInstanceOf(ReadsOnly::class);
});

it('reads the default branch\'s ledger alone when detached, with nothing passed of its own', function () use (
    $read,
    $ledger,
): void {
    $ledgers = $read(RunOn::detached(Scope::branch('main')));

    expect($ledgers->defaultBranch())->toEqual($ledger('src/A.php', 'a', 'now', 'main-passed'))
        ->and($ledgers->own())->toEqual(Ledger::empty())
        ->and($ledgers->written())->toEqual(Ledger::empty())
        ->and($ledgers->lastPassed())->toEqual(CannotTell::because(
            'The run has no ref of its own, so no commit of its own has passed.',
        ));
});

it('takes a proof whose key still matches from either ledger, and runs the rest', function () use ($read): void {
    $units = Units::of(
        Unit::file(Path::of('src/A.php')),
        Unit::file(Path::of('src/B.php')),
        Unit::file(Path::of('src/C.php')),
    );
    $keys = Keys::none()
        ->with(Path::of('src/A.php'), Digest::of('a'))
        ->with(Path::of('src/B.php'), Digest::of('b'))
        ->with(Path::of('src/C.php'), Digest::of('c'));
    $proving = $read(RunOn::at(Scope::pullRequest(7), Scope::branch('main')))
        ->proving($units, $keys, Digest::sha256Of('now'), RunProfile::standard());

    expect($proving->proved())->toHaveCount(2)
        ->and($proving->toRun())->toEqual(Units::of(Unit::file(Path::of('src/C.php'))))
        ->and($proving->ownScopeProofs())->toBe(1);
});

it('takes no proof of its own scope where proofs.ownScope says not to, and keeps the rest its own ledger learned', function () use ($store): void {
    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $keys = Keys::none()->with(Path::of('src/A.php'), Digest::of('a'))->with(Path::of('src/B.php'), Digest::of('b'));
    $ledgers = ledgersOn(RunOn::at(Scope::pullRequest(7), Scope::branch('main')), Writing::Auto, $store(), TakenProofs::DefaultBranchOnly);
    $proving = $ledgers->proving($units, $keys, Digest::sha256Of('now'), RunProfile::standard());

    expect($proving->toRun())->toEqual(Units::of(Unit::file(Path::of('src/B.php'))))
        ->and($proving->ownScopeProofs())->toBe(0)
        ->and($ledgers->own()->proofs())->toHaveCount(0)
        ->and($ledgers->timings()->secondsFor(Path::of('src/B.php')))->toEqual(Seconds::of(2.0))
        ->and($ledgers->lastPassed())->toEqual(Passed::of(Revision::ref('pr-passed'), 'check', 0));
});

it('proves and carries a run that records every killer only from proofs whose runs recorded every killer', function () use ($ledger): void {
    $store = new ProofStoreFake();
    $full = Run::of('local', Moment::at('2026-09-30T10:00:00Z'), Digest::sha256Of('now'))->recording(MatrixKind::Full);
    $store->write(Scope::branch('main'), Ledger::empty()->withProof(ofItsSource(Proof::of(Digest::of('a'), Path::of('src/A.php'), Mutants::none(), $full))));
    $store->write(Scope::pullRequest(7), $ledger('src/B.php', 'b', 'now', 'pr-passed'));
    $ledgers = ledgersOn(RunOn::at(Scope::pullRequest(7), Scope::branch('main')), Writing::Auto, $store);
    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $keys = Keys::none()->with(Path::of('src/A.php'), Digest::of('a'))->with(Path::of('src/B.php'), Digest::of('b'));
    $unreached = Reach::nothing(Packages::of(Trees::none()));

    expect($ledgers->proving($units, $keys, Digest::sha256Of('now'), RunProfile::standard()->recording(MatrixKind::Full))->toRun())
        ->toEqual(Units::of(Unit::file(Path::of('src/B.php'))))
        ->and($ledgers->proving($units, $keys, Digest::sha256Of('now'), RunProfile::standard())->toRun())->toEqual(Units::none())
        ->and($ledgers->considering($units, $unreached, RunProfile::standard()->recording(MatrixKind::Full), OwnOnly::none(), sourcesNow('src/A.php', 'src/B.php'))->considered())
        ->toEqual(Units::of(Unit::file(Path::of('src/B.php'))))
        ->and($ledgers->considering($units, $unreached, RunProfile::standard()->recording(MatrixKind::Full), OwnOnly::none(), sourcesNow('src/A.php', 'src/B.php'))->carried())->toHaveCount(1)
        ->and($ledgers->considering($units, $unreached, RunProfile::standard(), OwnOnly::none(), sourcesNow('src/A.php', 'src/B.php'))->carried())->toHaveCount(2);
});

it('carries no proof of a narrowed run into a run of every mutator and every test, and carries it into a run of its kind', function (array $narrowed, RunProfile $kind): void {
    $run = Run::of('github:1/1', Moment::at('2026-09-30T10:00:00Z'), Digest::sha256Of('now'));
    $key = Digest::sha256Of('narrowed');
    $proof = ofItsSource(Proof::of($key, Path::of('src/A.php'), Mutants::none(), $run));
    $file = json_decode(Gunzipped::of(LedgerFile::encode(Ledger::empty()->atBase(Digest::sha256Of('now'))->withProof($proof))), associative: true);
    $file = is_array($file) ? $file : [];
    $entry = Decoded::at(JsonText::compact($file), 'proofs', $key->value());
    $file['proofs'] = [$key->value() => [...(is_array($entry) ? $entry : []), ...$narrowed]];
    $store = new ProofStoreFake();
    $store->write(Scope::branch('main'), LedgerFile::decode(Gzip::pack(JsonText::compact($file))));
    $ledgers = ledgersOn(RunOn::at(Scope::pullRequest(7), Scope::branch('main')), Writing::Auto, $store);
    $units = Units::of(Unit::file(Path::of('src/A.php')));
    $unreached = Reach::nothing(Packages::of(Trees::none()));
    $considering = $ledgers->considering($units, $unreached, RunProfile::standard(), OwnOnly::none(), sourcesNow('src/A.php'));

    expect($considering->carried())->toHaveCount(0)
        ->and($considering->considered())->toEqual($units)
        ->and($ledgers->newest(RunProfile::standard())->of(Path::of('src/A.php')))->toBeInstanceOf(NeverProved::class)
        ->and($ledgers->considering($units, $unreached, $kind, OwnOnly::none(), sourcesNow('src/A.php'))->carried())->toHaveCount(1)
        ->and($ledgers->newest($kind)->of(Path::of('src/A.php')))->toBeInstanceOf(Proof::class);
})->with([
    'to the security mutators' => [['security' => true], fn(): RunProfile => RunProfile::standard()->securityOnly()],
    'to one suite' => [['suite' => 'unit'], fn(): RunProfile => RunProfile::standard()->inSuite(SuiteName::of('unit'))],
]);

it('carries a proof only of the source the unit has now, from whichever ledger holds one, and runs the unit where none is', function () use ($ledger): void {
    $store = new ProofStoreFake();
    $store->write(Scope::branch('main'), $ledger('src/A.php', 'a', 'then', 'main-passed')->withProof(
        Proof::of(Digest::of('b'), Path::of('src/B.php'), Mutants::none(), Run::of('local', Moment::at('2026-09-30T10:00:00Z'), Digest::sha256Of('then')))
            ->withInputs(Inputs::of(Digest::sha256Of('src/B.php as main had it'), Digest::sha256Of('mutation'))),
    ));
    $store->write(Scope::pullRequest(7), $ledger('src/C.php', 'c', 'then', 'pr-passed'));
    $ledgers = ledgersOn(RunOn::at(Scope::pullRequest(7), Scope::branch('main')), Writing::Auto, $store);
    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')), Unit::file(Path::of('src/C.php')));
    $unreached = Reach::nothing(Packages::of(Trees::none()));
    $considering = $ledgers->considering($units, $unreached, RunProfile::standard(), OwnOnly::none(), sourcesNow('src/A.php', 'src/B.php', 'src/C.php'));
    $undigested = $ledgers->considering($units, $unreached, RunProfile::standard(), OwnOnly::none(), Undigested::proof());

    expect($considering->considered())->toEqual(Units::of(Unit::file(Path::of('src/B.php'))))
        ->and(array_map(static fn(UnitResult $result): string => $result->unit()->path()->value(), [...$considering->carried()]))
        ->toBe(['src/A.php', 'src/C.php'])
        ->and($considering->ownScopeProofs())->toBe(1)
        ->and($undigested->considered())->toEqual($units)
        ->and($undigested->carried())->toHaveCount(0);
});

it('looks for no proof in a ledger that holds none at the base the keys are built on', function () use (
    $store,
    $ledger,
): void {
    $moved = $store();
    $moved->write(Scope::pullRequest(7), $ledger('src/B.php', 'b', 'before', 'pr-passed'));
    $ledgers = ledgersOn(RunOn::at(Scope::pullRequest(7), Scope::branch('main')), Writing::Auto, $moved);
    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $keys = Keys::none()->with(Path::of('src/A.php'), Digest::of('a'))->with(Path::of('src/B.php'), Digest::of('b'));
    $proving = $ledgers->proving($units, $keys, Digest::sha256Of('now'), RunProfile::standard());
    $atBefore = $ledgers->proving($units, $keys, Digest::sha256Of('before'), RunProfile::standard());

    expect($proving->toRun())->toEqual(Units::of(Unit::file(Path::of('src/B.php'))))
        ->and($proving->ownScopeProofs())->toBe(0)
        ->and($atBefore->toRun())->toEqual(Units::of(Unit::file(Path::of('src/A.php'))))
        ->and($atBefore->ownScopeProofs())->toBe(1);
});

it('takes no proof of either ledger where the run takes none, and keeps all else they learned', function () use ($store): void {
    $ledgers = ledgersOn(RunOn::at(Scope::pullRequest(7), Scope::branch('main')), Writing::Auto, $store(), TakenProofs::None);
    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $keys = Keys::none()->with(Path::of('src/A.php'), Digest::of('a'))->with(Path::of('src/B.php'), Digest::of('b'));

    expect($ledgers->proving($units, $keys, Digest::sha256Of('now'), RunProfile::standard())->toRun())->toEqual($units)
        ->and($ledgers->timings())->toHaveCount(2)
        ->and($ledgers->lastPassed())->toEqual(Passed::of(Revision::ref('pr-passed'), 'check', 0));
});

it('counts no timing twice', function () use ($read): void {
    expect($read(RunOn::at(Scope::branch('main'), Scope::branch('main')))->timings())->toEqual(Timings::of(
        Timing::of(Path::of('src/A.php'), Seconds::of(2.0), 'fake', Moment::at('2026-09-30T10:00:00Z')),
    ));
});

it('reads the kill history of every ledger, its own scope\'s where both know a mutant', function () use (
    $ledger,
): void {
    $mutant = MutantId::hash(Path::of('src/A.php'), 'Plus', '@@ @@', 0);
    $add = Enclosing::named(Path::of('src/A.php'), 'add');
    $killedBy = static fn(string $test): Ranking => Ranking::of(Kills::of(TestId::of($test), 1));
    $main = KillHistory::none()->withMutant($mutant, $killedBy('main'))->withFunction($add, $killedBy('main'));
    $own = KillHistory::none()->withMutant($mutant, $killedBy('own'));
    $store = new ProofStoreFake();
    $store->write(Scope::branch('main'), $ledger('src/A.php', 'a', 'now', 'main-passed')->withLearned($main));
    $store->write(Scope::pullRequest(7), $ledger('src/B.php', 'b', 'now', 'pr-passed')->withLearned($own));
    $killers = ledgersOn(RunOn::at(Scope::pullRequest(7), Scope::branch('main')), Writing::Auto, $store)->killers();

    expect($killers)->toEqual($own->and($main))
        ->and($killers->likelyKillers($mutant, $add))->toEqual(TestIds::of(TestId::of('own')))
        ->and([...$killers->functions()])->toHaveCount(1);
});

it('gives each unit its newest result in any ledger it read, its own scope\'s first of two as new', function (): void {
    $store = new ProofStoreFake();
    $proof = static fn(string $key, string $at): Proof => Proof::of(
        Digest::of($key),
        Path::of('src/A.php'),
        Mutants::none(),
        Run::of('local', Moment::at($at), Digest::sha256Of('now')),
    );
    $store->write(Scope::branch('main'), Ledger::empty()->withProof($proof('main', '2026-09-30T10:00:00Z')));
    $store->write(Scope::pullRequest(7), Ledger::empty()->withProof($proof('own', '2026-09-30T10:00:00Z')));
    $newer = new ProofStoreFake();
    $newer->write(Scope::branch('main'), Ledger::empty()->withProof($proof('main', '2026-09-30T11:00:00Z')));
    $newer->write(Scope::pullRequest(7), Ledger::empty()->withProof($proof('own', '2026-09-30T10:00:00Z')));
    $run = RunOn::at(Scope::pullRequest(7), Scope::branch('main'));
    $newest = static fn(ProofStoreFake $in): Proof|NeverProved => ledgersOn($run, Writing::Auto, $in)->newest(RunProfile::standard())->of(Path::of('src/A.php'));

    expect($newest($store))->toEqual($proof('own', '2026-09-30T10:00:00Z'))
        ->and($newest($newer))->toEqual($proof('main', '2026-09-30T11:00:00Z'));
});

it('proves a unit by a proof lent to the default branch where its key matches, as one of the default branch\'s, and carries none', function (): void {
    $store = new ProofStoreFake();
    $run = Run::of('github:pull', Moment::at('2026-09-30T10:00:00Z'), Digest::sha256Of('now'));
    $lent = Proofs::of(ofItsSource(Proof::of(Digest::of('a'), Path::of('src/A.php'), Mutants::none(), $run)));
    $store->write(Scope::branch('main'), Ledger::empty()->withProven(Proven::none()->lending($lent)));
    $ledgers = ledgersOn(RunOn::at(Scope::branch('main'), Scope::branch('main')), Writing::Auto, $store);
    $units = Units::of(Unit::file(Path::of('src/A.php')), Unit::file(Path::of('src/B.php')));
    $proving = $ledgers->proving(
        $units,
        Keys::none()->with(Path::of('src/A.php'), Digest::of('a'))->with(Path::of('src/B.php'), Digest::of('b')),
        Digest::sha256Of('now'),
        RunProfile::standard(),
    );
    $moved = $ledgers->proving($units, Keys::none()->with(Path::of('src/A.php'), Digest::of('moved')), Digest::sha256Of('now'), RunProfile::standard());
    $unreached = Reach::nothing(Packages::of(Trees::none()));

    expect($proving->toRun())->toEqual(Units::of(Unit::file(Path::of('src/B.php'))))
        ->and($proving->ownScopeProofs())->toBe(0)
        ->and($moved->toRun())->toEqual($units)
        ->and($ledgers->considering($units, $unreached, RunProfile::standard(), OwnOnly::none(), sourcesNow('src/A.php', 'src/B.php'))->carried())
        ->toHaveCount(0);
});
