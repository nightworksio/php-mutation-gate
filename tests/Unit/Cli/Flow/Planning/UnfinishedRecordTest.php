<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Cli\Flow\Mode;
use NightWorksIO\MutationGate\Cli\Flow\Planning;
use NightWorksIO\MutationGate\Cli\Flow\Workspace;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Cost\MutantSites;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Matrix\MatrixKind;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\Mutators;
use NightWorksIO\MutationGate\Core\Mutant\NativeIds;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Plan\Cut;
use NightWorksIO\MutationGate\Core\Plan\Plan;
use NightWorksIO\MutationGate\Core\Plan\Shard;
use NightWorksIO\MutationGate\Core\Proof\Digests;
use NightWorksIO\MutationGate\Core\Proof\Ledger;
use NightWorksIO\MutationGate\Core\Proof\MutantsLeft;
use NightWorksIO\MutationGate\Core\Proof\Proof;
use NightWorksIO\MutationGate\Core\Proof\Proven;
use NightWorksIO\MutationGate\Core\Proof\Run;
use NightWorksIO\MutationGate\Core\Proof\Scope;
use NightWorksIO\MutationGate\Core\Proof\Undigested;
use NightWorksIO\MutationGate\Core\Runner\CoverageRun;
use NightWorksIO\MutationGate\Core\Runner\RunnerBehaviour;
use NightWorksIO\MutationGate\Core\Runner\ShardOpening;
use NightWorksIO\MutationGate\Core\Runner\Withheld;
use NightWorksIO\MutationGate\Core\Test\TestCases;
use NightWorksIO\MutationGate\Core\Test\WholeSuite;
use NightWorksIO\MutationGate\Core\Verdict\MutantJudgement;
use NightWorksIO\MutationGate\Tests\Fakes\ProofStoreFake;
use NightWorksIO\MutationGate\Tests\Fakes\RunnerFake;
use NightWorksIO\MutationGate\Tests\Support\Flows;
use NightWorksIO\MutationGate\Tests\Support\Judged;
use NightWorksIO\MutationGate\Tests\Support\Moment;
use NightWorksIO\MutationGate\Tests\Support\Planned;
use NightWorksIO\MutationGate\Tests\Support\Scratch;

afterEach(function (): void {
    Scratch::sweep();
});

/** A runner's opening that readies nothing and whose runs leave out the mutants the plan names as judged, or make each. */
function openingLeavingOutJudged(bool $leavesOut): ShardOpening
{
    return new readonly class ($leavesOut) implements ShardOpening {
        public function __construct(private bool $leavesOut)
        {
        }

        public function readied(CoverageMap $whole, Paths $files, TestCases $cases): NotGiven
        {
            return NotGiven::value();
        }

        public function made(Paths $files, Mutators $mutators, Withheld $withheld): MutantSites
        {
            return MutantSites::none();
        }

        public function leavesOutJudged(): bool
        {
            return $this->leavesOut;
        }
    };
}

it('prices a unit an earlier run left a record of by its mutants left to run, where the runner leaves the rest out', function (): void {
    $project = Flows::project();
    $plan = static fn(ShardOpening $opening, object ...$ports): Plan|CannotJudge => Planned::from(new Planning(
        Flows::adapters(
            $project,
            [],
            RunnerFake::ofTheFixture()->behaving(RunnerBehaviour::standard()->readyingOpening($opening)),
            ...$ports,
        ),
        Flows::settings(),
        Flows::setup(),
    )->plan(Mode::full(), CoverageRun::of(WholeSuite::tests(), Workspace::coverage()), Cut::exactly(1), MatrixKind::FirstKiller));
    $leavingOut = openingLeavingOutJudged(leavesOut: true);
    $whole = $plan($leavingOut);
    $key = $whole instanceof Plan ? $whole->keys()->keyOf(Path::of('src/Money.php')) : $whole;
    $base = $whole instanceof Plan ? $whole->base() : $whole;
    $digests = $whole instanceof Plan ? $whole->digests() : $whole;
    $record = Proof::of(
        $key instanceof Digest ? $key : Digest::sha256Of('no key'),
        Path::of('src/Money.php'),
        Mutants::of(Judged::mutant('judged', MutantJudgement::Killed)->mutant()),
        Run::of('main', Moment::at('2026-09-29T12:00:00Z'), $base instanceof Digest ? $base : Digest::sha256Of('no base')),
    )->withInputs($digests instanceof Digests ? $digests->inputsOf(Path::of('src/Money.php'), Paths::none()) : Undigested::proof());
    $store = new ProofStoreFake();
    $store->write(Scope::branch('main'), Ledger::empty()->withProven(
        Proven::none()->withUnfinished($record, NativeIds::of('judged'))->leaving($record->key(), MutantsLeft::of(3)),
    ));
    $cost = static fn(Plan|CannotJudge $planned): float => $planned instanceof Plan
        ? array_sum(array_map(static fn(Shard $shard): float => $shard->estimate()->units()->seconds(), [...$planned->shards()]))
        : 0.0;

    expect($key)->toBeInstanceOf(Digest::class)
        ->and($cost($whole))->toBeGreaterThan(0.0)
        ->and($cost($plan(openingLeavingOutJudged(leavesOut: false), $store)))->toBe($cost($whole))
        ->and($cost($whole) - $cost($plan($leavingOut, $store)))->toEqualWithDelta(0.25, 0.0001);
});
