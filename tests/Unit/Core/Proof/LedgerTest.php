<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Analysis\AnalyserHistories;
use NightWorksIO\MutationGate\Core\Analysis\AnalyserHistory;
use NightWorksIO\MutationGate\Core\Analysis\AnalyserIdentity;
use NightWorksIO\MutationGate\Core\Analysis\CheckTime;
use NightWorksIO\MutationGate\Core\Analysis\RejectionRate;
use NightWorksIO\MutationGate\Core\Change\CannotTell;
use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\Config\Name;
use NightWorksIO\MutationGate\Core\Cost\MutatorTallies;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\Mutation;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\NativeIds;
use NightWorksIO\MutationGate\Core\Mutant\RunnerMutatorName;
use NightWorksIO\MutationGate\Core\Order\Enclosing;
use NightWorksIO\MutationGate\Core\Order\KillHistory;
use NightWorksIO\MutationGate\Core\Order\Kills;
use NightWorksIO\MutationGate\Core\Order\Ranking;
use NightWorksIO\MutationGate\Core\Proof\Bases;
use NightWorksIO\MutationGate\Core\Proof\LastRun;
use NightWorksIO\MutationGate\Core\Proof\Ledger;
use NightWorksIO\MutationGate\Core\Proof\LedgerFile;
use NightWorksIO\MutationGate\Core\Proof\MutantsLeft;
use NightWorksIO\MutationGate\Core\Proof\Passed;
use NightWorksIO\MutationGate\Core\Proof\Proof;
use NightWorksIO\MutationGate\Core\Proof\Proofs;
use NightWorksIO\MutationGate\Core\Proof\Proven;
use NightWorksIO\MutationGate\Core\Proof\Run;
use NightWorksIO\MutationGate\Core\Proof\RunProfile;
use NightWorksIO\MutationGate\Core\Proof\ScopeRuns;
use NightWorksIO\MutationGate\Core\Proof\Timing;
use NightWorksIO\MutationGate\Core\Proof\Timings;
use NightWorksIO\MutationGate\Core\Pruning\Survival;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Tests\Support\JudgedCommits;
use NightWorksIO\MutationGate\Tests\Support\Moment;
use NightWorksIO\MutationGate\Tests\Support\PruningCases;
use NightWorksIO\MutationGate\Tests\Support\Tallies;

$proof = static fn(string $key, string $unit): Proof => Proof::of(
    Digest::of($key),
    Path::of($unit),
    Mutants::none(),
    Run::of('local', Moment::at('2026-09-29T20:48:17Z'), Digest::of(str_repeat('b', 64))),
);
$timing = static fn(string $unit, float $seconds, string $at = '2026-09-29T20:00:00Z'): Timing => Timing::of(
    Path::of($unit),
    Seconds::of($seconds),
    'pest',
    Moment::at($at),
);

it('has proved nothing to begin with', function (): void {
    $ledger = Ledger::empty();

    expect($ledger->proofs())->toEqual(Proofs::none())
        ->and($ledger->timings())->toEqual(Timings::none())
        ->and($ledger->runs()->passed())->toEqual(CannotTell::because('No commit of this scope has passed yet.'));
});

it('holds proofs, timings and the newest passing commit of its scope', function () use ($proof, $timing): void {
    $ledger = Ledger::empty()
        ->withProof($proof('9c1e', 'src/Money.php'))
        ->withTimings(Timings::of($timing('src/Money.php', 12.4)))
        ->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('5eeca8f'), 'mutation-gate', 0)))
        ->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('206b4e0'), 'mutation-gate', 0)));

    expect($ledger->proofs())->toEqual(Proofs::of($proof('9c1e', 'src/Money.php')))
        ->and($ledger->timings())->toEqual(Timings::of($timing('src/Money.php', 12.4)))
        ->and($ledger->runs()->passed())->toEqual(Passed::of(Revision::ref('206b4e0'), 'mutation-gate', 0));
});

it('drops the proof under a key and keeps the rest', function () use ($proof, $timing): void {
    $ledger = Ledger::empty()
        ->withProof($proof('a', 'src/A.php'))
        ->withProof($proof('b', 'src/B.php'))
        ->withTimings(Timings::of($timing('src/A.php', 1.0)))
        ->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('5eeca8f'), 'mutation-gate', 0)))
        ->withoutProof(Digest::of('a'));

    expect($ledger->proofs())->toEqual(Proofs::of($proof('b', 'src/B.php')))
        ->and($ledger->timings())->toEqual(Timings::of($timing('src/A.php', 1.0)))
        ->and($ledger->runs()->passed())->toEqual(Passed::of(Revision::ref('5eeca8f'), 'mutation-gate', 0));
});

it('takes what a shard measured, each unit keeping its newest timing', function () use ($proof, $timing): void {
    $ledger = Ledger::empty()
        ->withProof($proof('a', 'src/A.php'))
        ->withTimings(Timings::of($timing('src/A.php', 1.0, '2026-09-29T21:00:00Z')))
        ->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('5eeca8f'), 'mutation-gate', 0)))
        ->withTimings(Timings::of($timing('src/A.php', 9.0), $timing('src/B.php', 2.0)));

    expect($ledger->timings())->toEqual(Timings::of($timing('src/A.php', 1.0, '2026-09-29T21:00:00Z'), $timing('src/B.php', 2.0)))
        ->and($ledger->proofs())->toEqual(Proofs::of($proof('a', 'src/A.php')))
        ->and($ledger->runs()->passed())->toEqual(Passed::of(Revision::ref('5eeca8f'), 'mutation-gate', 0));
});

it('reads another scope\'s ledger beside its own, its own proofs and passing commit first', function () use ($proof, $timing): void {
    $ours = Ledger::empty()
        ->withProof($proof('a', 'src/Ours.php'))
        ->withTimings(Timings::of($timing('src/A.php', 1.0)))
        ->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('5eeca8f'), 'mutation-gate', 0)));
    $theirs = Ledger::empty()
        ->withProof($proof('a', 'src/Theirs.php'))
        ->withProof($proof('b', 'src/B.php'))
        ->withTimings(Timings::of($timing('src/A.php', 3.0, '2026-09-29T21:00:00Z')))
        ->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('206b4e0'), 'mutation-gate', 0)));
    $read = $ours->and($theirs);

    expect($read->proofs())->toEqual(Proofs::of($proof('a', 'src/Ours.php'), $proof('b', 'src/B.php')))
        ->and($read->timings())->toEqual(Timings::of($timing('src/A.php', 3.0, '2026-09-29T21:00:00Z')))
        ->and($read->runs()->passed())->toEqual(Passed::of(Revision::ref('5eeca8f'), 'mutation-gate', 0))
        ->and(Ledger::empty()->and($theirs)->runs()->passed())->toEqual(CannotTell::because('No commit of this scope has passed yet.'));
});

it('leaves the ledger it came from as it was', function () use ($proof, $timing): void {
    $ledger = Ledger::empty();
    $ledger->withProof($proof('a', 'src/A.php'));
    $ledger->withTimings(Timings::of($timing('src/A.php', 1.0)));
    $ledger->withTimings(Timings::of($timing('src/A.php', 1.0)));
    $ledger->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('5eeca8f'), 'mutation-gate', 0)));

    expect($ledger)->toEqual(Ledger::empty());
});

it('takes many proofs at once, keeping its own where both prove a key', function () use ($proof): void {
    $ledger = Ledger::empty()->withProof($proof(str_repeat('a', 64), 'src/Held.php'));

    $taken = $ledger->withProofs(Proofs::of(
        $proof(str_repeat('a', 64), 'src/Other.php'),
        $proof(str_repeat('b', 64), 'src/B.php'),
    ));

    expect($taken->proofs())->toEqual(Proofs::of(
        $proof(str_repeat('a', 64), 'src/Held.php'),
        $proof(str_repeat('b', 64), 'src/B.php'),
    ))
        ->and($ledger->proofs())->toHaveCount(1);
});

it('holds the bases its runs keyed at, the most recently seen first, whatever else changes', function () use ($proof, $timing): void {
    $first = Digest::of(str_repeat('1', 64));
    $second = Digest::of(str_repeat('2', 64));
    $ledger = Ledger::empty()
        ->atBase($first)
        ->atBase($second)
        ->withProof($proof(str_repeat('a', 64), 'src/A.php'))
        ->withProofs(Proofs::none())
        ->withoutProof(Digest::of(str_repeat('a', 64)))
        ->withTimings(Timings::of($timing('src/A.php', 1.0)))
        ->withTimings(Timings::none())
        ->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('206b4e0'), 'mutation-gate', 0)));

    expect(Ledger::empty()->bases())->toEqual(Bases::none())
        ->and($ledger->bases())->toEqual(Bases::of($second, $first))
        ->and($ledger->atBase($first)->bases())->toEqual(Bases::of($first, $second))
        ->and(Ledger::empty()->withBases(Bases::of($first))->withBases(Bases::of($second, $first))->bases())->toEqual(Bases::of($first, $second))
        ->and(Ledger::empty()->atBase($second)->and(Ledger::empty()->atBase($first))->bases())->toEqual(Bases::of($second, $first));
});

it('holds the kill history a run learned, reads its own before another scope\'s, and keeps the functions of files that exist', function (): void {
    $add = Enclosing::named(Path::of('src/Money.php'), 'add');
    $total = Enclosing::named(Path::of('src/Cart.php'), 'total');
    $mine = KillHistory::none()->withFunction($add, Ranking::of(Kills::of(TestId::of('mine'), 1)));
    $default = KillHistory::none()
        ->withFunction($add, Ranking::of(Kills::of(TestId::of('default'), 3)))
        ->withFunction($total, Ranking::of(Kills::of(TestId::of('default'), 1)));
    $read = Ledger::empty()->withLearned($mine)->and(Ledger::empty()->withLearned($default));

    expect(Ledger::empty()->learned()->killers())->toEqual(KillHistory::none())
        ->and($read->learned()->killers())->toEqual($mine->and($default))
        ->and($read->keepingKillersIn(Paths::of(Path::of('src/Money.php')))->learned()->killers())
        ->toEqual($mine->and($default)->onlyIn(Paths::of(Path::of('src/Money.php'))));
});

it('holds what each mutator\'s newest mutants came to, and reads its own before another scope\'s', function (): void {
    $own = Survival::none()->with(Name::of('pest'), PruningCases::window('Plus', '1', 'mine'));
    $other = Survival::none()->with(Name::of('pest'), PruningCases::window('Plus', '0'))
        ->with(Name::of('pest'), PruningCases::window('Minus', '0'));
    $read = Ledger::empty()->withLearned($own)->and(Ledger::empty()->withLearned($other));

    expect(Ledger::empty()->learned()->survival())->toEqual(Survival::none())
        ->and($read->learned()->survival()->of(Name::of('pest'), RunnerMutatorName::of('Plus'))->last())->toBe('mine')
        ->and($read->learned()->survival()->of(Name::of('pest'), RunnerMutatorName::of('Minus'))->outcomes())->toBe('0');
});

it('holds what each mutator\'s mutants cost and found, and reads its own before another scope\'s', function (): void {
    $own = Tallies::holding(Tallies::of('pest', 'Plus', 1, 1, 0, 0, 1.0));
    $other = Tallies::holding(Tallies::of('pest', 'Plus', 5, 5, 0, 0, 5.0), Tallies::of('pest', 'Minus', 2, 2, 0, 0, 2.0));
    $read = Ledger::empty()->withLearned($own)->and(Ledger::empty()->withLearned($other));

    expect(Ledger::empty()->learned()->tallies())->toEqual(MutatorTallies::none())
        ->and($read->learned()->tallies()->of(Name::of('pest'), RunnerMutatorName::of('Plus'))->mutants())->toBe(1)
        ->and($read->learned()->tallies()->of(Name::of('pest'), RunnerMutatorName::of('Minus'))->mutants())->toBe(2)
        ->and($read->keepingKillersIn(Paths::none())->learned()->tallies())->toEqual($own->and($other));
});

it('holds what a run learned of the analysers, and reads its own before another scope\'s', function (): void {
    $phpstan = AnalyserIdentity::of('phpstan', '2.1.30', Digest::of(str_repeat('a', 64)));
    $plus = Mutation::of('Plus', MutatorFamily::Arithmetic, "-+\n+-");
    $own = AnalyserHistories::none()->with(AnalyserHistory::of('phpstan')->withRate(RejectionRate::of('Plus', 3, 1)));
    $other = AnalyserHistories::none()->with(AnalyserHistory::of('phpstan')
        ->withRate(RejectionRate::of('Plus', 90, 0))
        ->withTime(CheckTime::of(90, Seconds::of(45.0))));
    $read = Ledger::empty()->withLearned($own)->and(Ledger::empty()->withLearned($other));

    expect(Ledger::empty()->learned()->analysers())->toEqual(AnalyserHistories::none())
        ->and(Ledger::empty()->withLearned($own)->learned()->analysers())->toBe($own)
        ->and($read->learned()->analysers()->of($phpstan)->rateOf($plus))->toEqual(RejectionRate::of('Plus', 3, 1))
        ->and($read->learned()->analysers()->of($phpstan)->time())->toEqual(CheckTime::of(90, Seconds::of(45.0)));
});

it('holds the newest commit whose run judged every unit it considered, and reads another scope\'s beside its own, its own first', function (): void {
    $kind = RunProfile::standard();
    $ours = Ledger::empty()->withRuns(ScopeRuns::none()->lastRunAt(LastRun::of(JudgedCommits::of('5eeca8f'), 'mutation / verdict', $kind)));
    $theirs = Ledger::empty()->withRuns(ScopeRuns::none()->lastRunAt(LastRun::of(JudgedCommits::of('206b4e0'), 'mutation / verdict', $kind)));

    expect(Ledger::empty()->runs()->lastRun())->toEqual(CannotTell::because('No run of this scope has judged every unit it considered yet.'))
        ->and($ours->runs()->lastRun())->toEqual(LastRun::of(JudgedCommits::of('5eeca8f'), 'mutation / verdict', $kind))
        ->and($ours->and($theirs)->runs()->lastRun())->toEqual(LastRun::of(JudgedCommits::of('5eeca8f'), 'mutation / verdict', $kind))
        ->and(Ledger::empty()->and($theirs)->runs()->lastRun())->toBeInstanceOf(CannotTell::class)
        ->and($ours->runs()->passing(Passed::of(Revision::ref('206b4e0'), 'mutation / verdict', 0))->lastRun())
        ->toEqual(LastRun::of(JudgedCommits::of('5eeca8f'), 'mutation / verdict', $kind))
        ->and($ours->runs()->cutShort()->lastRun())->toBeInstanceOf(CannotTell::class)
        ->and($ours->runs()->cutShort()->passed())->toEqual($ours->runs()->passed());
});

it('holds the proofs another scope lends it apart from its own, through all it is told, and never writes them', function () use ($proof, $timing): void {
    $lent = Proofs::of($proof(str_repeat('c', 64), 'src/Lent.php'));
    $ledger = Ledger::empty()->withProven(Proven::none()->withProof($proof(str_repeat('a', 64), 'src/Money.php'))->lending($lent));
    $other = Ledger::empty()->withProven(Proven::none()->lending(Proofs::of($proof(str_repeat('d', 64), 'src/Other.php'))));
    $told = $ledger
        ->withTimings(Timings::of($timing('src/Money.php', 1.0)))
        ->atBase(Digest::of(str_repeat('b', 64)))
        ->withRuns(ScopeRuns::none())
        ->withLearned(Survival::none())
        ->keepingKillersIn(Paths::none())
        ->withoutProof(Digest::of(str_repeat('a', 64)));
    $units = static fn(Proofs $proofs): array => array_map(static fn(Proof $held): string => $held->unit()->value(), [...$proofs]);

    expect($units($ledger->proofs()))->toBe(['src/Money.php'])
        ->and($units($ledger->proven()->lent()))->toBe(['src/Lent.php'])
        ->and($units($told->proven()->lent()))->toBe(['src/Lent.php'])
        ->and($units($ledger->and($other)->proven()->lent()))->toBe(['src/Lent.php', 'src/Other.php'])
        ->and($units($ledger->withProven(Proven::none())->proven()->lent()))->toBe([])
        ->and($units(Ledger::empty()->proven()->lent()))->toBe([])
        ->and($units(LedgerFile::decode(LedgerFile::encode($ledger))->proven()->lent()))->toBe([]);
});

it('holds the records of units that did not run to the end apart from its proofs, one under each key, its own first', function () use ($proof, $timing): void {
    $first = $proof(str_repeat('a', 64), 'src/Money.php');
    $again = $proof(str_repeat('a', 64), 'src/Wallet.php');
    $other = $proof(str_repeat('b', 64), 'src/Other.php');
    $proven = Proven::none()->withUnfinished($first, NativeIds::none())->withUnfinished($again, NativeIds::none());
    $ledger = Ledger::empty()->withProven($proven);
    $told = $ledger
        ->withProof($other)
        ->withTimings(Timings::of($timing('src/Money.php', 1.0)))
        ->atBase(Digest::of(str_repeat('c', 64)))
        ->withRuns(ScopeRuns::none())
        ->withLearned(Survival::none())
        ->keepingKillersIn(Paths::none());
    $theirs = Ledger::empty()->withProven(Proven::none()->withUnfinished($first, NativeIds::none())->withUnfinished($other, NativeIds::none()));
    $units = static fn(Proofs $proofs): array => array_map(static fn(Proof $held): string => $held->unit()->value(), [...$proofs]);

    expect($units($proven->unfinished()))->toBe(['src/Wallet.php'])
        ->and($units($proven->proofs()))->toBe([])
        ->and($units($told->proven()->unfinished()))->toBe(['src/Wallet.php'])
        ->and($units($told->proofs()))->toBe(['src/Other.php'])
        ->and($units($ledger->and($theirs)->proven()->unfinished()))->toBe(['src/Wallet.php', 'src/Other.php'])
        ->and($units(Proven::none()->unfinished()))->toBe([]);
});

it('lets a unit\'s proof take the place of its record under the same key, and keeps the records of other keys', function () use ($proof): void {
    $record = $proof(str_repeat('a', 64), 'src/Money.php');
    $other = $proof(str_repeat('b', 64), 'src/Wallet.php');
    $proven = Proven::none()->withUnfinished($record, NativeIds::none())->withUnfinished($other, NativeIds::none())->withProof($proof(str_repeat('a', 64), 'src/Money.php'));
    $units = static fn(Proofs $proofs): array => array_map(static fn(Proof $held): string => $held->unit()->value(), [...$proofs]);

    expect($units($proven->unfinished()))->toBe(['src/Wallet.php'])
        ->and($units($proven->proofs()))->toBe(['src/Money.php']);
});

it('holds how many mutants each record left, until a proof or a newer record takes the record\'s place', function () use ($proof): void {
    $key = Digest::of(str_repeat('a', 64));
    $other = Digest::of(str_repeat('b', 64));
    $record = $proof(str_repeat('a', 64), 'src/Money.php');
    $proven = Proven::none()->withUnfinished($record, NativeIds::none())->leaving($key, MutantsLeft::of(3));
    $theirs = Proven::none()->withUnfinished($proof(str_repeat('b', 64), 'src/Wallet.php'), NativeIds::none())->leaving($other, MutantsLeft::of(5))->leaving($key, MutantsLeft::of(9));

    expect($proven->leftOf($key)->count())->toBe(3)
        ->and($proven->leftOf($other)->count())->toBe(0)
        ->and($proven->leaving($key, MutantsLeft::of(2))->leftOf($key)->count())->toBe(2)
        ->and($proven->withProofs(Proofs::none())->withoutProof($other)->lending(Proofs::none())->leftOf($key)->count())->toBe(3)
        ->and($proven->and($theirs)->leftOf($key)->count())->toBe(3)
        ->and($proven->and($theirs)->leftOf($other)->count())->toBe(5)
        ->and($proven->leaving($other, MutantsLeft::of(5))->withProof($record)->leftOf($key)->count())->toBe(0)
        ->and($proven->leaving($other, MutantsLeft::of(5))->withProof($record)->leftOf($other)->count())->toBe(5)
        ->and($proven->leaving($other, MutantsLeft::of(5))->withUnfinished($record, NativeIds::none())->leftOf($key)->count())->toBe(0)
        ->and($proven->leaving($other, MutantsLeft::of(5))->withUnfinished($record, NativeIds::none())->leftOf($other)->count())->toBe(5);
});
