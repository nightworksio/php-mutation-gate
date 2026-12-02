<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\Cluster\Cluster;
use NightWorksIO\MutationGate\Core\Comment\Cap;
use NightWorksIO\MutationGate\Core\Comment\Detail;
use NightWorksIO\MutationGate\Core\Comment\Section;
use NightWorksIO\MutationGate\Core\Comment\Toggle;
use NightWorksIO\MutationGate\Core\Config\CommentCaps;
use NightWorksIO\MutationGate\Core\Config\CommentShows;
use NightWorksIO\MutationGate\Core\Config\CommentToggles;
use NightWorksIO\MutationGate\Core\Config\Listed;
use NightWorksIO\MutationGate\Core\Cost\NoHistory;
use NightWorksIO\MutationGate\Core\Cost\SavingsWindow;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Lines;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\GateCommand;
use NightWorksIO\MutationGate\Core\Matrix\MatrixKind;
use NightWorksIO\MutationGate\Core\Mutant\Ended;
use NightWorksIO\MutationGate\Core\Mutant\Evidence;
use NightWorksIO\MutationGate\Core\Mutant\Evidences;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\Reason;
use NightWorksIO\MutationGate\Core\Mutant\Unevidenced;
use NightWorksIO\MutationGate\Core\Plan\StandsBecause;
use NightWorksIO\MutationGate\Core\Plan\Unchanged;
use NightWorksIO\MutationGate\Core\Proof\Passed;
use NightWorksIO\MutationGate\Core\Reach\Packages;
use NightWorksIO\MutationGate\Core\Reach\Reach;
use NightWorksIO\MutationGate\Core\Report\ClusterText;
use NightWorksIO\MutationGate\Core\Report\CostReportText;
use NightWorksIO\MutationGate\Core\Report\CostText;
use NightWorksIO\MutationGate\Core\Report\Escape;
use NightWorksIO\MutationGate\Core\Report\ItemShown;
use NightWorksIO\MutationGate\Core\Report\Markdown;
use NightWorksIO\MutationGate\Core\Report\MarkdownItems;
use NightWorksIO\MutationGate\Core\Report\MutantText;
use NightWorksIO\MutationGate\Core\Report\Overview;
use NightWorksIO\MutationGate\Core\Report\SavingsText;
use NightWorksIO\MutationGate\Core\Report\SetText;
use NightWorksIO\MutationGate\Core\Report\Trend;
use NightWorksIO\MutationGate\Core\Runner\Uncovered;
use NightWorksIO\MutationGate\Core\Sample\Estimate;
use NightWorksIO\MutationGate\Core\Sample\Stratum;
use NightWorksIO\MutationGate\Core\Sample\Tally;
use NightWorksIO\MutationGate\Core\Score\Floor;
use NightWorksIO\MutationGate\Core\Score\Score;
use NightWorksIO\MutationGate\Core\Score\Unrecorded;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Core\Time\Instant;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Core\Tree\Package;
use NightWorksIO\MutationGate\Core\Tree\Tree;
use NightWorksIO\MutationGate\Core\Tree\Trees;
use NightWorksIO\MutationGate\Core\Verdict\HeldSets;
use NightWorksIO\MutationGate\Core\Verdict\JudgedMutant;
use NightWorksIO\MutationGate\Core\Verdict\JudgedMutants;
use NightWorksIO\MutationGate\Core\Verdict\JudgedUnits;
use NightWorksIO\MutationGate\Core\Verdict\MutantJudgement;
use NightWorksIO\MutationGate\Core\Verdict\NewCodeVerdicts;
use NightWorksIO\MutationGate\Core\Verdict\SecurityVerdicts;
use NightWorksIO\MutationGate\Core\Verdict\TreeVerdict;
use NightWorksIO\MutationGate\Core\Verdict\TreeVerdicts;
use NightWorksIO\MutationGate\Core\Verdict\Verdict;
use NightWorksIO\MutationGate\Tests\Support\Clustered;
use NightWorksIO\MutationGate\Tests\Support\CostReports;
use NightWorksIO\MutationGate\Tests\Support\Growth;
use NightWorksIO\MutationGate\Tests\Support\Judged;
use NightWorksIO\MutationGate\Tests\Support\Killings;
use NightWorksIO\MutationGate\Tests\Support\ManyMutants;
use NightWorksIO\MutationGate\Tests\Support\Owners;
use NightWorksIO\MutationGate\Tests\Support\PruningCases;
use NightWorksIO\MutationGate\Tests\Support\Sampled;
use NightWorksIO\MutationGate\Tests\Support\Secured;
use NightWorksIO\MutationGate\Tests\Support\Verdicts;

$run = 'https://github.com/octo/gate/actions/runs/7';

it('writes the sticky comment: the verdict, trees, new code, survivors on changed lines, unjudged and flaky, the ignored, failures, warnings and the run', function (): void {
    $survivor = Verdicts::survivor();
    $id = static fn(int $at): string => iterator_to_array(Verdicts::everyJudgement(), preserve_keys: false)[$at]->mutant()->id()->value();
    expect(Markdown::comment(Verdicts::failing(), CommentShows::unfolded()))->toBe(implode("\n\n", [
        '<!-- mutation-gate -->',
        '## mutation-gate: failed',
        'The project scores 44.44%.',
        implode("\n", [
            '| Tree | Floor | Score | Against the base | Result |',
            '|---|---|---|---|---|',
            '| <code>src</code> | 80.00% | 44.44% | -2.50 | failed |',
            '| <code>app/Legacy</code> | exempt |  |  | exempt: Replaced by the new billing module |',
            '| <code>src/Empty</code> | 90.00% | nothing to mutate |  | nothing-to-mutate |',
        ]),
        '- New code scores 0.00%, below its floor of 100.00%.',
        '### Survivors on changed lines (1)',
        implode("\n\n", [
            '<details><summary><code>src/Money.php:7</code> LessToLessOrEqual, survived</summary>',
            "~~~diff\n--- Original\n+++ New\n@@ @@\n-        if (\$amount < \$limit) {\n+        if (\$amount <= \$limit) {\n~~~",
            'Add a test that uses a value at the boundary of <code>$amount &lt; $limit</code>. It is judged by <code>MoneyTest::fits</code>, <code>MoneyTest::refuses</code>, <code>PriceTest::adds</code> and 1 more.',
            sprintf('<code>vendor/bin/mutation-gate reproduce %s</code>', $survivor->mutant()->id()->value()),
            '</details>',
        ]),
        '### Unjudged and flaky (2)',
        implode("\n", [
            '| Mutant | Mutator | Judgement | What the tests miss | Command |',
            '|---|---|---|---|---|',
            sprintf('| <code>src/Order.php:3</code> | MethodCallRemoval | flaky | Its tests killed it on one run and let it survive on another, so they are the suspects. It is judged by <code>OrderTest::saves</code>. | <code>vendor/bin/mutation-gate reproduce %s</code> |', $id(3)),
            sprintf('| <code>src/Order.php:5</code> | DecrementInteger | unjudged | The run&apos;s budget ran out before it. Nothing judged it, so it counts as not killed. | <code>vendor/bin/mutation-gate reproduce %s</code> |', $id(4)),
        ]),
        '### Ignored (2)',
        implode("\n", [
            '| Mutant | Mutator | Id | Why it is ignored |',
            '|---|---|---|---|',
            '| <code>src/Log.php:4</code> | MethodCallRemoval | <code>1fbb0cb71a10</code> | Logging is asserted in the integration suite |',
            '| <code>src/Log.php:6</code> | Concat | <code>33b077f96af4</code> | ignored by a native marker |',
        ]),
        '### Failures',
        '- The ignore of 3f9a1c2b7d04 matched no mutant. Remove it.',
        '### Warnings',
        '- src/Kernel.php is run by 412 of 430 tests and nothing holds it.',
        sprintf("%s\n", Markdown::REPORT_SLOT),
    ]));
});

it('says the run cannot judge, and why, before its failures', function (): void {
    $comment = Markdown::comment(Verdicts::named('cannot judge'), CommentShows::unfolded());

    expect($comment)->toStartWith("<!-- mutation-gate -->\n\n## mutation-gate: cannot-judge\n")
        ->and($comment)->toContain(sprintf(
            "### Cannot judge\n\n- %s\n\n### Failures\n\n- The ignore of 3f9a1c2b7d04 matched no mutant. Remove it.",
            Verdicts::UNJUDGED,
        ));
});

it('says whose earlier verdict stands in place of the project\'s score, in the comment and the step summary alike', function () use ($run): void {
    $at = Instant::at(new DateTimeImmutable('2026-10-01T12:00:00Z'));
    $standing = Verdict::of(TreeVerdicts::standingOn(Unchanged::standing(StandsBecause::NothingReached, Passed::of(Revision::ref('5eeca8f0'), 'mutation / verdict', 0)->passedAt($at), $at)));

    expect(Markdown::comment($standing, CommentShows::unfolded()))->toContain("## mutation-gate: passed\n\nThe default branch's earlier verdict at 5eeca8f0 stands.\n")
        ->and(Markdown::summary($standing, $run, SavingsWindow::standard(), new DateTimeImmutable('2026-10-01T12:00:00Z')))->toContain("\n\nThe default branch's earlier verdict at 5eeca8f0 stands.\n")
        ->and(Markdown::comment($standing, CommentShows::unfolded()))->not->toContain('The project has nothing to mutate.');
});

it('writes the comment of a passing run, with the floors that can rise and a run cut short', function (): void {
    expect(Markdown::comment(Verdicts::passing()->cutShort(), CommentShows::unfolded()))->toBe(implode("\n\n", [
        '<!-- mutation-gate -->',
        '## mutation-gate: passed',
        'The project scores 100.00%. The run stopped before it judged every mutant.',
        "| Tree | Floor | Score | Against the base | Result |\n|---|---|---|---|---|\n| <code>src</code> | 80.00% | 100.00% |  | passed |",
        '### Floors that can rise',
        '- <code>src</code> to 100.00%',
        'Raise them with `vendor/bin/mutation-gate baseline --write`, and commit the baseline.',
        sprintf("%s\n", Markdown::REPORT_SLOT),
    ]));
});

it('comments on up to 20 survivors on changed lines, 20 unjudged or flaky and 20 ignored, then says how many more', function (): void {
    $lines = Lines::of(...array_map(Line::of(...), range(1, 25)));
    $reach = Reach::nothing(Packages::of(Trees::none()))->withLines(Path::of('src/Money.php'), $lines);
    $mutants = [];

    foreach (range(1, 25) as $line) {
        $mutants[] = JudgedMutant::of(Verdicts::mutant(sprintf('src/Money.php:%d', $line), 'Plus', MutatorFamily::None, ''), MutantJudgement::Survived)->within($reach);
        $mutants[] = JudgedMutant::of(Verdicts::mutant(sprintf('src/Order.php:%d', $line), 'Plus', MutatorFamily::None, ''), MutantJudgement::Flaky);
        $mutants[] = JudgedMutant::of(Verdicts::mutant(sprintf('src/Price.php:%d', $line), 'Plus', MutatorFamily::None, ''), MutantJudgement::Survived);
        $mutants[] = JudgedMutant::of(Verdicts::mutant(sprintf('src/Log.php:%d', $line), 'Plus', MutatorFamily::None, ''), MutantJudgement::Ignored);
    }

    $comment = Markdown::comment(Verdicts::of(Floor::of(80), ...$mutants), CommentShows::unfolded());

    expect(substr_count($comment, '<details>'))->toBe(20)
        ->and(substr_count($comment, '| <code>src/Order.php:'))->toBe(20)
        ->and(substr_count($comment, '| <code>src/Log.php:'))->toBe(20)
        ->and($comment)->not->toContain('src/Price.php')
        ->and($comment)->toContain('### Survivors on changed lines (25)')
        ->and($comment)->toContain('### Unjudged and flaky (25)')
        ->and($comment)->toContain('### Ignored (25)')
        ->and(substr_count($comment, 'And 5 more; the JSON report lists every one.'))->toBe(3);
});

it('writes the step summary with every mutant counted as not killed in one table, and every ignored one in another', function () use ($run): void {
    $summary = Markdown::summary(Verdicts::failing(), $run, SavingsWindow::standard(), Verdicts::clockNow());

    expect($summary)->toStartWith("## mutation-gate: failed\n\nThe project scores 44.44%.")
        ->and($summary)->not->toContain(Markdown::MARKER)
        ->and($summary)->toContain("### Not killed (5)\n\n| Mutant | Mutator | Judgement | What the tests miss | Command |")
        ->and($summary)->toContain(implode("\n", [
            "### Ignored (2)\n",
            '| Mutant | Mutator | Id | Why it is ignored |',
            '|---|---|---|---|',
            '| <code>src/Log.php:4</code> | MethodCallRemoval | <code>1fbb0cb71a10</code> | Logging is asserted in the integration suite |',
            '| <code>src/Log.php:6</code> | Concat | <code>33b077f96af4</code> | ignored by a native marker |',
        ]))
        ->and(substr_count($summary, '| <code>vendor/bin/mutation-gate reproduce '))->toBe(5)
        ->and($summary)->not->toContain('<details>')
        ->and($summary)->toEndWith(sprintf("[The run](%s) keeps the HTML report among its artifacts.\n", $run));
});

it('names no run in a step summary of a run it does not know', function () use ($run): void {
    $named = Markdown::summary(Verdicts::failing(), $run, SavingsWindow::standard(), Verdicts::clockNow());

    expect(Markdown::summary(Verdicts::failing(), '', SavingsWindow::standard(), Verdicts::clockNow()))
        ->toBe(str_replace(sprintf("\n\n[The run](%s) keeps the HTML report among its artifacts.", $run), '', $named));
});

it('writes what each suite alone kills in the step summary, and never in the comment', function () use ($run): void {
    $verdict = Killings::suited(MatrixKind::FirstKiller);

    expect(Markdown::summary($verdict, $run, SavingsWindow::standard(), Verdicts::clockNow()))->toContain(implode("\n", [
        "### Suites\n",
        '| Suite | Covered | Killed | Score |',
        '|---|---|---|---|',
        '| <code>unit</code> | 3 | 2 | at least 66.66% |',
        "| <code>feature</code> | 2 | 1 | at least 50.00% |\n",
        'Each is a lower bound, from first killers: <code>vendor/bin/mutation-gate run --kill-matrix=full</code> makes it exact.',
    ]))
        ->and(Markdown::summary(Killings::suited(MatrixKind::Full), $run, SavingsWindow::standard(), Verdicts::clockNow()))
        ->toContain('| <code>unit</code> | 3 | 2 | 66.66% |')
        ->and(Markdown::summary(Killings::unplaced(), $run, SavingsWindow::standard(), Verdicts::clockNow()))
        ->toContain("### Suites\n\nThe runner named no test, so no suite can be scored.")
        ->and(Markdown::comment($verdict, CommentShows::unfolded()))->not->toContain('Suites');
});

it('writes a hostile suite\'s name in the step summary as inert text in one table cell', function () use ($run): void {
    $summary = Markdown::summary(Killings::hostile(), $run, SavingsWindow::standard(), Verdicts::clockNow());

    expect($summary)->toContain('| <code>&lt;script&gt;alert(1)&lt;/script&gt;&#124;x &#91;31mred</code> | 3 | 2 | 66.66% |')
        ->and($summary)->not->toContain('<script>')
        ->and($summary)->not->toContain("\e");
});

it('fits the step summary into the size one step may write, saying how many it left out', function (): void {
    $mutants = [];

    foreach (range(1, 300) as $line) {
        $mutants[] = JudgedMutant::of(Verdicts::mutant(sprintf('src/%s.php:%d', str_repeat('LongName', 600), $line), 'Plus', MutatorFamily::None, ''), MutantJudgement::Survived);
    }

    $summary = Markdown::summary(Verdicts::of(Floor::of(80), ...$mutants), '', SavingsWindow::standard(), Verdicts::clockNow());

    expect(strlen($summary))->toBeLessThanOrEqual(Markdown::SUMMARY_BYTES)
        ->and($summary)->toContain('### Not killed (300)')
        ->and($summary)->toMatch('/And \d+ more; the JSON report lists every one\./');
});

it('keeps a step summary of exactly the mebibyte one step may write whole, and cuts one a byte past it', function (): void {
    $judged = static fn(int $line, int $length): JudgedMutant => JudgedMutant::of(
        Verdicts::mutant(sprintf('src/%s.php:%d', str_repeat('a', $length), $line), 'Plus', MutatorFamily::None, ''),
        MutantJudgement::Survived,
    );
    $summary = static fn(int $length): string => Markdown::summary(
        Verdicts::of(Floor::of(80), $judged(3, 1), $judged(4, $length)),
        '',
        SavingsWindow::standard(),
        Verdicts::clockNow(),
    );
    $fits = 1_048_576 - (strlen($summary(2)) - 2);

    expect(strlen($summary($fits)))->toBe(1_048_576)
        ->and($summary($fits))->toContain(str_repeat('a', $fits))
        ->and($summary($fits + 1))->not->toContain(str_repeat('a', $fits + 1))
        ->and($summary($fits + 1))->toContain('And 1 more; the JSON report lists every one.');
});

it('fits a step summary whose one survivor alone is past the size one step may write, by showing none', function (): void {
    $huge = JudgedMutant::of(Verdicts::mutant(sprintf('src/%s.php:3', str_repeat('a', 1_100_000)), 'Plus', MutatorFamily::None, ''), MutantJudgement::Survived);
    $summary = Markdown::summary(Verdicts::of(Floor::of(80), $huge), '', SavingsWindow::standard(), Verdicts::clockNow());

    expect(strlen($summary))->toBeLessThanOrEqual(1_048_576)
        ->and($summary)->toContain('### Not killed (1)')
        ->and($summary)->toContain('And 1 more; the JSON report lists every one.');
});

it('stops cutting once it shows no survivor, even where what is left is past the size one step may write', function (): void {
    $path = sprintf('src/%s', str_repeat('a', 1_100_000));
    $tree = TreeVerdict::judged(
        Tree::at(Path::of($path), Floor::of(80), Package::at(Path::root())),
        Unrecorded::floor(),
        JudgedUnits::none(),
        JudgedMutants::of(JudgedMutant::of(Verdicts::mutant(sprintf('%s/Money.php:3', $path), 'Plus', MutatorFamily::None, ''), MutantJudgement::Survived)),
        Uncovered::Count,
    );
    $summary = Markdown::summary(Verdict::of(TreeVerdicts::of($tree)), '', SavingsWindow::standard(), Verdicts::clockNow());

    expect($summary)->toContain('And 1 more; the JSON report lists every one.')
        ->and($summary)->not->toContain('| Mutant | Mutator |');
});

it('fits the ignored mutants of a step summary into the size one step may write, saying how many it left out', function (): void {
    $reason = Reason::that(str_repeat('Asserted in the integration suite. ', 400));
    $mutants = [];

    foreach (range(1, 300) as $line) {
        $mutants[] = JudgedMutant::of(Verdicts::mutant(sprintf('src/Log.php:%d', $line), 'Plus', MutatorFamily::None, '')->because($reason), MutantJudgement::Ignored);
    }

    $summary = Markdown::summary(Verdicts::of(Floor::of(80), ...$mutants), '', SavingsWindow::standard(), Verdicts::clockNow());

    expect(strlen($summary))->toBeLessThanOrEqual(Markdown::SUMMARY_BYTES)
        ->and($summary)->toContain('### Ignored (300)')
        ->and($summary)->toContain('| <code>src/Log.php:1</code> |')
        ->and($summary)->toMatch('/And \d+ more; the JSON report lists every one\./');
});

it('lets no reason the config wrote become markup, a mention or a new cell', function (): void {
    $ignored = JudgedMutant::of(
        Verdicts::mutant('src/Log.php:3', 'Plus', MutatorFamily::None, '')->because(Reason::that('a | b <script> @octocat')),
        MutantJudgement::Ignored,
    );

    expect(Markdown::comment(Verdicts::of(Floor::of(80), $ignored), CommentShows::unfolded()))
        ->toContain(sprintf('| <code>src/Log.php:3</code> | Plus | <code>%s</code> | a &#124; b &lt;script&gt; &#64;octocat |', $ignored->mutant()->id()->value()));
});

it('lets no output of a kill left unjudged for want of evidence become markup, a link, a mention or a new cell', function (): void {
    $base = Verdicts::mutant('src/Log.php:3', 'Plus', MutatorFamily::None, '');
    $killed = Mutant::of($base->id(), $base->nativeId(), $base->location(), $base->mutation(), MutantStatus::Killed, Seconds::of(0.1));
    $ended = Ended::of(1, signalled: false, printed: "<script>alert(1)</script> | [x](https://evil) @octocat\n::error::forged");
    $unjudged = [...Unevidenced::judged(Mutants::of($killed), Evidences::none()->with($killed->id(), Evidence::none()->withEnded($ended)))][0];
    $comment = Markdown::comment(Verdicts::of(Floor::of(80), JudgedMutant::of($unjudged, MutantJudgement::Unjudged)), CommentShows::unfolded());

    expect($comment)->not->toContain('<script')
        ->and($comment)->not->toContain('@octocat')
        ->and($comment)->not->toContain('[x]')
        ->and($comment)->not->toContain("\n::error::")
        ->and($comment)->toContain('&lt;script&gt;');
});

it('lets nothing the project wrote become markup, a link, a mention or a new cell', function (): void {
    $hostile = JudgedMutant::of(
        Verdicts::mutant('src/<img src=x>|@octocat.php:3', '[x](https://evil)', MutatorFamily::None, "@@ @@\n-a ~~~ </details>\n+b\n"),
        MutantJudgement::Flaky,
    )->judgedBy(TestIds::of(TestId::of('it @octocat </code><script>')));
    $comment = Markdown::comment(Verdicts::of(Floor::of(80), $hostile), CommentShows::unfolded());

    expect($comment)->not->toContain('<img')
        ->and($comment)->not->toContain('<script')
        ->and($comment)->not->toContain('@octocat')
        ->and($comment)->not->toContain('[x]')
        ->and($comment)->toContain('src/&lt;img src=x&gt;&#124;&#64;octocat.php:3')
        ->and(array_values(array_filter(explode("\n", $comment), static fn(string $line): bool => str_contains($line, 'octocat.php'))))
        ->toBe([sprintf(
            '| <code>src/&lt;img src=x&gt;&#124;&#64;octocat.php:3</code> | &#91;x&#93;(https:&#47;&#47;evil) | flaky | %s | <code>%s</code> |',
            'Its tests killed it on one run and let it survive on another, so they are the suspects. It is judged by <code>it &#64;octocat &lt;/code&gt;&lt;script&gt;</code>.',
            $hostile->reproduce(GateCommand::installed()),
        )]);
});

it('says what the run took and saved under the verdict, and folds what it cost into the comment\'s end', function (): void {
    $comment = Markdown::comment(Verdicts::named('accounted'), CommentShows::unfolded());
    expect($comment)->toStartWith(sprintf(
        "%s\n\n## mutation-gate: failed\n\n%s\n\nThe project scores 44.44%%.",
        Markdown::MARKER,
        SavingsText::of(Verdicts::named('accounted'), NoHistory::yet()),
    ))
        ->and($comment)->toEndWith(sprintf("\n\n%s\n", CostText::of(Verdicts::named('accounted'))))
        ->and(Markdown::comment(Verdicts::failing(), CommentShows::unfolded()))->not->toContain('What this run cost');
});

it('says under the verdict what pruning left out, in the comment and the step summary alike', function () use ($run): void {
    $verdict = Verdicts::failing()->withAccount(Verdicts::account()->withPruning(PruningCases::account()));
    $pruned = "\nPruned: 2 mutators on 1 unit; 3 mutants carried from runs of the last 7 days.\n\nThe project scores 44.44%.";

    expect(Markdown::comment($verdict, CommentShows::unfolded()))->toContain($pruned)
        ->and(Markdown::summary($verdict, $run, SavingsWindow::standard(), Verdicts::clockNow()))->toContain($pruned);
});

it('adds to the step summary what the default branch saved lately', function () use ($run): void {
    $verdict = Verdicts::failing()->withAccount(Verdicts::account()->after(Trend::decode(
        '{"format": 1, "runs": [{"commit": "a", "time": "2026-09-10T00:00:00Z", "trees": {}, "runnerSeconds": 60, "fullRunSeconds": 3660}]}',
    )));
    $summary = Markdown::summary($verdict, $run, SavingsWindow::standard(), Verdicts::clockNow());

    expect($summary)->toContain(sprintf(
        "%s\nIn the last 30 days the gate saved 2h 27m of runner time.\n\nThe project scores 44.44%%.",
        SavingsText::of($verdict, NoHistory::yet()),
    ))
        ->and(Markdown::summary(Verdicts::named('accounted'), $run, SavingsWindow::standard(), Verdicts::clockNow()))->not->toContain('In the last 30 days')
        ->and(Markdown::summary(Verdicts::named('accounted'), $run, SavingsWindow::standard(), Verdicts::clockNow()))->not->toContain('What this run cost');
});

/**
 * The clusters of the clustered verdict, its expression then its gap.
 *
 * @return list<Cluster>
 */
function commentedClusters(): array
{
    return iterator_to_array(Clustered::verdict()->trees()->clusters(), preserve_keys: false);
}

/** A cluster as the comment folds it: where it is, its size, each member's diff, one hint and its stub. */
function clusterDetails(Cluster $cluster): string
{
    $diffs = [];

    foreach ($cluster->members() as $member) {
        $diffs[] = sprintf("~~~diff\n%s\n~~~", rtrim($member->mutant()->mutation()->diff(), "\n"));
    }

    $at = $cluster->representative()->mutant()->location()->start()->number();

    return implode("\n\n", [
        sprintf('<details><summary><code>src/Cart.php:%d</code> %s</summary>', $at, ClusterText::size($cluster)),
        ...$diffs,
        Escape::text(ClusterText::hint($cluster)),
        sprintf('<code>vendor/bin/mutation-gate stub %s</code>', $cluster->id()->value()),
        '</details>',
    ]);
}

it('comments on a cluster as one item, with its members\' diffs, one hint and its stub command', function (): void {
    [$expression, $gap] = commentedClusters();

    expect(Markdown::comment(Clustered::verdict(), CommentShows::unfolded()))->toContain(implode("\n\n", [
        '### Survivors on changed lines (6)',
        clusterDetails($expression),
        clusterDetails($gap),
    ]));
});

it('counts a cluster as one item toward the comment\'s 20, and the survivors in the heading one by one', function (): void {
    $lines = Lines::of(...array_map(Line::of(...), range(1, 20)));
    $reach = Reach::nothing(Packages::of(Trees::none()))->withLines(Path::of('src/Price.php'), $lines);
    $mutants = Clustered::listed(Clustered::survivors()->clustered(Uncovered::Count, Clustered::sources()));

    foreach (range(1, 20) as $line) {
        $mutants[] = JudgedMutant::of(Verdicts::mutant(sprintf('src/Price.php:%d', $line), 'Plus', MutatorFamily::None, ''), MutantJudgement::Survived)->within($reach);
    }

    $comment = Markdown::comment(Verdicts::of(Floor::of(80), ...$mutants), CommentShows::unfolded());

    expect($comment)->toContain('### Survivors on changed lines (26)')
        ->and(substr_count($comment, '<details>'))->toBe(20)
        ->and(substr_count($comment, '3 survivors, one'))->toBe(2)
        ->and($comment)->toContain('And 2 more; the JSON report lists every one.');
});

it('writes a cluster as one row of the step summary, with its size and its stub command', function (): void {
    [$expression, $gap] = commentedClusters();
    $row = static fn(Cluster $cluster): string => sprintf(
        '| <code>src/Cart.php:%d</code> | %s | survived | %s | <code>vendor/bin/mutation-gate stub %s</code> |',
        $cluster->representative()->mutant()->location()->start()->number(),
        ClusterText::size($cluster),
        Escape::text(ClusterText::hint($cluster)),
        $cluster->id()->value(),
    );
    $summary = Markdown::summary(Clustered::verdict(), '', SavingsWindow::standard(), Verdicts::clockNow());

    expect($summary)->toContain(implode("\n", [
        '### Not killed (7)',
        '',
        '| Mutant | Mutator | Judgement | What the tests miss | Command |',
        '|---|---|---|---|---|',
        $row($expression),
        $row($gap),
    ]))
        ->and($summary)->toContain('| <code>src/Cart.php:11</code> | FalseValue | survived | ')
        ->and(substr_count($summary, '| <code>src/Cart.php:'))->toBe(3);
});

it('comments on the security survivors in a section before the trees, and lists each security set with the new code', function () use ($run): void {
    $comment = Markdown::comment(Verdicts::secured(), CommentShows::unfolded());
    $section = strpos($comment, '### Security survivors (1)');
    $trees = strpos($comment, '| Tree | Floor | Score | Against the base | Result |');

    expect($section)->toBeInt()
        ->and($trees)->toBeGreaterThan($section === false ? PHP_INT_MAX : $section)
        ->and($comment)->toContain("- New code scores 0.00%, below its floor of 100.00%.\n- Security scores 0.00%, below its floor of 100.00%.\n- Security in packages/billing scores 100.00% against its floor of 50.00%.")
        ->and($comment)->toContain('### Survivors on changed lines (1)')
        ->and(substr_count($comment, '<code>src/Auth.php:3</code>'))->toBe(1)
        ->and($comment)->toContain("### Floors that can rise\n\n- <code>security set of packages/billing</code> to 100.00%")
        ->and(Markdown::summary(Verdicts::secured(), $run, SavingsWindow::standard(), Verdicts::clockNow()))->toContain('- Security scores 0.00%, below its floor of 100.00%.');
});

it('comments on up to 20 security survivors, then says how many more', function (): void {
    $survivors = array_map(static fn(int $line): JudgedMutant => Secured::mutant(MutantJudgement::Survived, $line), range(1, 25));
    $verdict = Verdict::of(TreeVerdicts::of(Secured::tree('src/Auth.php', Package::at(Path::root()), Floor::of(0), ...$survivors)))
        ->withSets(HeldSets::of(NewCodeVerdicts::none(), SecurityVerdicts::of(
            Secured::set('.', Floor::of(100), Unrecorded::floor(), ...$survivors),
        )));
    $comment = Markdown::comment($verdict, CommentShows::unfolded());

    expect(substr_count($comment, '<details>'))->toBe(20)
        ->and($comment)->toContain('<code>src/Auth.php:1</code>')
        ->and($comment)->toContain('### Security survivors (25)')
        ->and($comment)->toContain('And 5 more; the JSON report lists every one.');
});

it('lists a security survivor on a changed line only among the security survivors', function (): void {
    $comment = Markdown::comment(Verdicts::securedOnAChangedLine(), CommentShows::unfolded());
    expect($comment)->toContain('### Security survivors (1)')
        ->and($comment)->toContain('### Survivors on changed lines (1)')
        ->and(substr_count($comment, '<code>src/Auth.php:3</code>'))->toBe(1);
});

it('cuts each diff it shows, so one mutated line of any length cannot swell the comment past what GitHub takes', function (): void {
    $reach = Reach::nothing(Packages::of(Trees::none()))->withLines(Path::of('src/Money.php'), Lines::of(Line::of(3)));
    $long = sprintf("-%s\n+%s", str_repeat('a', 70_000), str_repeat('b', 70_000));
    $huge = JudgedMutant::of(Verdicts::mutant('src/Money.php:3', 'Plus', MutatorFamily::None, $long), MutantJudgement::Survived)->within($reach);
    $comment = Markdown::comment(Verdicts::of(Floor::of(80), $huge), CommentShows::unfolded());

    expect(mb_strlen($comment))->toBeLessThanOrEqual(Markdown::COMMENT_CHARACTERS)
        ->and($comment)->toContain(sprintf("~~~diff\n-%s…\n~~~", str_repeat('a', 1_498)))
        ->and($comment)->toContain('### Survivors on changed lines (1)');
});

it('fits the comment into what GitHub takes, showing half as many mutants each time, and says how many it left out', function (): void {
    $lines = Lines::of(...array_map(Line::of(...), range(1, 20)));
    $reach = Reach::nothing(Packages::of(Trees::none()))->withLines(Path::of('src/Money.php'), $lines);
    $mutants = [];

    foreach (range(1, 20) as $line) {
        $diff = sprintf('-%s', str_repeat(sprintf('%d', $line % 10), MarkdownItems::SHOWN_CHARACTERS * 2));
        $mutants[] = JudgedMutant::of(Verdicts::mutant(sprintf('src/Money.php:%d', $line), 'Plus', MutatorFamily::None, $diff), MutantJudgement::Survived)->within($reach);
        $mutants[] = JudgedMutant::of(Verdicts::mutant(sprintf('src/%s.php:%d', str_repeat('Order', 600), $line), 'Plus', MutatorFamily::None, ''), MutantJudgement::Flaky);
    }

    $comment = Markdown::comment(Verdicts::of(Floor::of(80), ...$mutants), CommentShows::unfolded());
    $shown = substr_count($comment, '<details>');

    expect(mb_strlen($comment))->toBeLessThanOrEqual(Markdown::COMMENT_CHARACTERS)
        ->and($shown)->toBeIn([10, 5, 2, 1])
        ->and($comment)->toContain(sprintf('And %d more; the JSON report lists every one.', 20 - $shown))
        ->and($comment)->toContain('### Survivors on changed lines (20)');
});

it('stops cutting the comment once it shows no mutant, even where what is left is past what GitHub takes', function (): void {
    $path = sprintf('src/%s', str_repeat('a', 70_000));
    $tree = TreeVerdict::judged(
        Tree::at(Path::of($path), Floor::of(80), Package::at(Path::root())),
        Unrecorded::floor(),
        JudgedUnits::none(),
        JudgedMutants::of(JudgedMutant::of(Verdicts::mutant(sprintf('%s/Money.php:3', $path), 'Plus', MutatorFamily::None, ''), MutantJudgement::Flaky)),
        Uncovered::Count,
    );
    $comment = Markdown::comment(Verdict::of(TreeVerdicts::of($tree)), CommentShows::unfolded());

    expect($comment)->toContain('And 1 more; the JSON report lists every one.')
        ->and($comment)->not->toContain('| Mutant | Mutator |');
});

it('cuts the hint of each mutant it shows, in a block or a row, so one cannot swell the comment past what GitHub takes', function (string $judgement): void {
    $reach = Reach::nothing(Packages::of(Trees::none()))->withLines(Path::of('src/Money.php'), Lines::of(Line::of(3)));
    $tests = TestIds::of(TestId::of(str_repeat('a', 70_000)));
    $judged = JudgedMutant::of(Verdicts::mutant('src/Money.php:3', 'Plus', MutatorFamily::None, ''), MutantJudgement::from($judgement))
        ->within($reach)
        ->judgedBy($tests);
    $comment = Markdown::comment(Verdicts::of(Floor::of(80), $judged), CommentShows::unfolded());

    expect(mb_strlen($comment))->toBeLessThanOrEqual(Markdown::COMMENT_CHARACTERS)
        ->and($comment)->toContain('src/Money.php:3')
        ->and($comment)->toContain('…')
        ->and($comment)->not->toContain('And 1 more; the JSON report lists every one.');
})->with(['survived', 'flaky']);

it('keeps a comment of exactly what GitHub takes whole, and cuts one a character past it', function (): void {
    $gitHubTakes = 65_536;
    $comment = static fn(int $length): string => Markdown::comment(
        Verdicts::of(
            Floor::of(80),
            JudgedMutant::of(Verdicts::mutant('src/Money.php:3', 'Plus', MutatorFamily::None, ''), MutantJudgement::Flaky),
            JudgedMutant::of(Verdicts::mutant(sprintf('src/%s.php:4', str_repeat('é', $length)), 'Plus', MutatorFamily::None, ''), MutantJudgement::Flaky),
        ),
        CommentShows::unfolded(),
    );
    $fits = $gitHubTakes - (mb_strlen($comment(2)) - 2);
    $whole = $comment($fits);

    expect(mb_strlen($whole))->toBe($gitHubTakes)
        ->and($whole)->toContain(str_repeat('é', $fits))
        ->and($comment($fits + 1))->not->toContain(str_repeat('é', $fits + 1))
        ->and($comment($fits + 1))->toContain('And 1 more; the JSON report lists every one.');
});

it('marks a survivor its unit\'s last result gave because the plan pruned its mutator, in a table row and a details summary', function (): void {
    $carried = JudgedMutant::of(Verdicts::survivor()->mutant(), MutantJudgement::Survived, carriedPruned: true);

    expect(implode("\n", MarkdownItems::table([$carried], 1, GateCommand::installed(), ItemShown::standard())))->toContain('| LessToLessOrEqual | survived, carried (pruned) |')
        ->and(implode("\n", MarkdownItems::details([$carried], 1, GateCommand::installed(), ItemShown::standard())))->toContain('LessToLessOrEqual, survived, carried (pruned)</summary>');
});

it('heads the comment of a sampled run as sampled, and prints each sampled tree\'s estimate', function (): void {
    $comment = Markdown::comment(Sampled::verdict(Floor::of(60)), CommentShows::unfolded());

    expect($comment)->toContain('## mutation-gate: passed, sampled')
        ->and($comment)->toContain(SetText::SAMPLED)
        ->and($comment)->toContain('| <code>src</code> | 60.00% | about 75.55% (60.70%–85.26%) |  | passed |')
        ->and(Markdown::comment(Verdicts::passing(), CommentShows::unfolded()))->not->toContain('sampled');
});

it('compares a sampled run\'s tree with the base only where the run knew it exactly', function (): void {
    $exact = TreeVerdict::judged(
        Tree::at(Path::of('src'), Floor::of(50), Package::at(Path::root())),
        Unrecorded::floor(),
        JudgedUnits::none(),
        Judged::mutants(MutantJudgement::Killed, MutantJudgement::Survived),
        Uncovered::Count,
        Estimate::of(Tally::of(1, 2), 1, Stratum::none(), Sampled::sample()),
    )->comparedWith(Score::ofHundredths(4_000));
    $sampled = Sampled::tree(Floor::of(60), 'app')->comparedWith(Score::ofHundredths(4_000));

    expect(Markdown::comment(Verdict::of(TreeVerdicts::of($exact, $sampled)), CommentShows::unfolded()))
        ->toContain('| <code>src</code> | 50.00% | 50.00% | +10.00 | passed |')
        ->toContain('| <code>app</code> | 60.00% | about 75.55% (60.70%–85.26%) |  | passed |');
});

it('comments on the survivors on changed lines under their owner group, each with its count, after the score of each group the change touched', function (): void {
    $comment = Markdown::comment(Owners::verdict(), CommentShows::unfolded());

    expect($comment)->toContain(implode("\n\n", [
        '- Code owned by &#64;acme/payments &#64;jo scores 33.33%.',
        '### Survivors on changed lines (1)',
        '#### &#64;acme/payments &#64;jo (1)',
        '<details><summary><code>src/Billing/Pay.php:2</code> LessThan, survived</summary>',
    ]))
        ->and($comment)->not->toContain('@acme')
        ->and($comment)->not->toContain('&#64;acme/web')
        ->and($comment)->not->toContain('#### unowned');
});

it('heads each owner group of the comment with a placeholder for each owner, under owners.mention first, and the summary with text', function () use ($run): void {
    $comment = Markdown::comment(Owners::mentioned(), CommentShows::unfolded());
    $summary = Markdown::summary(Owners::mentioned(), $run, SavingsWindow::standard(), Verdicts::clockNow());

    expect($comment)->toContain(sprintf(
        "### Survivors on changed lines (1)\n\n#### %s %s (1)\n",
        '<!-- mutation-gate: mention @acme/payments -->',
        '<!-- mutation-gate: mention @jo -->',
    ))
        ->and($comment)->toContain('- Code owned by &#64;acme/payments &#64;jo scores 33.33%.')
        ->and($summary)->toContain('#### &#64;acme/payments &#64;jo (2)')
        ->and($summary)->not->toContain('mutation-gate: mention');
});

it('writes every mutant not killed in the step summary under its owner group, in a table each', function () use ($run): void {
    $summary = Markdown::summary(Owners::verdict(), $run, SavingsWindow::standard(), Verdicts::clockNow());

    expect($summary)->toContain('### Not killed (3)')
        ->and($summary)->toContain(implode("\n", [
            '#### &#64;acme/payments &#64;jo (2)',
            '',
            '| Mutant | Mutator | Judgement | What the tests miss | Command |',
        ]))
        ->and($summary)->toContain(implode("\n", [
            '#### unowned (1)',
            '',
            '| Mutant | Mutator | Judgement | What the tests miss | Command |',
        ]))
        ->and(strpos($summary, '#### &#64;acme/payments'))->toBeLessThan((int) strpos($summary, '#### unowned'))
        ->and($summary)->not->toContain('@acme');
});

it('comments each owner with a floor against it before the groups the change touched', function (): void {
    expect(Markdown::comment(Owners::floored(), CommentShows::unfolded()))->toContain(implode("\n", [
        '- Code owned by &#64;acme/payments scores 33.33%, below its floor of 50.00%.',
        '- Code owned by &#64;acme/web scores 100.00% against its floor of 50.00%.',
        '- Code owned by &#64;acme/payments &#64;jo scores 33.33%.',
    ]));
});

it('lists which tests fail without any mutant under Cannot judge, the mutants they leave out nested under them', function (): void {
    $failing = Verdicts::failingUnmutated();

    expect(Markdown::comment(Verdicts::of(Floor::of(50), $failing), CommentShows::unfolded()))->toContain(sprintf(
        "### Cannot judge\n\n- %s\n  - %s",
        'The tests fail without any mutant: MoneyTest::adds',
        Escape::code(MutantText::heading($failing)),
    ));
});

it('writes the comment and the step summary in time linear in the mutants', function () use ($run): void {
    $written = static function (int $size) use ($run): Closure {
        $verdict = ManyMutants::verdict($size);

        return static fn(): int => strlen(Markdown::comment($verdict, CommentShows::unfolded())) + strlen(Markdown::summary($verdict, $run, SavingsWindow::standard(), new DateTimeImmutable('2026-10-01T12:00:00Z')));
    };

    expect(Markdown::summary(ManyMutants::verdict(8), $run, SavingsWindow::standard(), new DateTimeImmutable('2026-10-01T12:00:00Z')))->toContain('## Not killed (2)')
        ->and(Growth::of(250, $written))->toBeLessThan(Growth::LINEAR);
});

/** A survivor rules find something to try for, on a changed line, beside a kill they find nothing for. */
function attemptedCommentVerdict(): Verdict
{
    $reach = Reach::nothing(Packages::of(Trees::none()))->withLines(Path::of('src/A.php'), Lines::of(Line::of(1)));
    $mutant = static fn(string $at): Mutant => Verdicts::mutant($at, 'Plus', MutatorFamily::Arithmetic, Verdicts::diff('$a + 1', '$a - 1'));

    return Verdicts::of(
        Floor::of(80),
        JudgedMutant::of($mutant('src/A.php:1'), MutantJudgement::Survived)->within($reach),
        JudgedMutant::of($mutant('src/A.php:2'), MutantJudgement::Killed),
    );
}

it('says what to try under a survivor in the pull request comment', function (): void {
    expect(Markdown::comment(attemptedCommentVerdict(), CommentShows::unfolded()))->toContain(implode("\n", ['with a non-zero operand.', '', 'Try: use <code>$a</code> at 3.', '', '']));
});

it('shows the verdict, the trees and the heatmap open by default and folds every other section, or opens those comment.open lists', function (): void {
    $folded = Markdown::comment(Verdicts::failing(), CommentShows::of());
    $opened = Markdown::comment(Verdicts::failing(), CommentShows::of(open: Listed::of(Section::Verdict, Section::Sets)));

    expect($folded)->toContain("| Tree | Floor | Score | Against the base | Result |")
        ->and($folded)->toContain('<details><summary>Sets</summary>')
        ->and($opened)->not->toContain('<details><summary>Sets</summary>')
        ->and($opened)->toContain('<details><summary>Trees</summary>')
        ->and($folded)->not->toContain('<details><summary>What the run cost</summary>')
        ->and(Markdown::comment(Verdicts::failing(), CommentShows::unfolded()))->not->toContain('<details><summary>Sets</summary>');
});

it('leaves out a list comment.<cap>.most sets to 0, and shows the survivors as table rows where comment.survivors.detail says', function (): void {
    $none = Markdown::comment(Verdicts::failing(), CommentShows::of(caps: CommentCaps::capping(Cap::Survivors, 0)));
    $rows = Markdown::comment(Verdicts::failing(), CommentShows::of(detail: Detail::Row));
    $quiet = Markdown::comment(Verdicts::failing(), CommentShows::of(toggles: CommentToggles::off(Toggle::Reproduce), detail: Detail::Row));

    expect($none)->not->toContain('Survivors on changed lines')
        ->and($rows)->toContain('| Mutant | Mutator | Judgement | What the tests miss | Command |')
        ->and($quiet)->toContain("| Mutant | Mutator | Judgement | What the tests miss |\n|---|---|---|---|\n");
});

it('shows a list alone at its own comment.<cap>.most where every other list is left out, whichever list it is', function (Cap $cap, string $verdict, string $shown, string $not): void {
    $caps = CommentCaps::none();

    foreach ([Cap::Survivors, Cap::Security, Cap::Unjudged, Cap::Ignored] as $each) {
        $caps = $caps->over(CommentCaps::capping($each, $each === $cap ? 1 : 0));
    }

    $comment = Markdown::comment(Verdicts::named($verdict), CommentShows::unfolded()->over(CommentShows::of(caps: $caps)));

    expect($comment)->toContain($shown)
        ->and($comment)->not->toContain($not);
})->with([
    'the survivors' => [Cap::Survivors, 'failing', '### Survivors on changed lines (1)', '### Ignored (2)'],
    'the security survivors' => [Cap::Security, 'secured', '<code>src/Auth.php:3</code>', '### Ignored (2)'],
    'the unjudged' => [Cap::Unjudged, 'failing', '<code>src/Order.php:3</code>', '### Ignored (2)'],
    'the ignored' => [Cap::Ignored, 'failing', '<code>src/Log.php:4</code>', '### Unjudged and flaky (2)'],
]);

it('shows no list where every comment.<cap>.most is 0', function (): void {
    $caps = CommentCaps::none();

    foreach ([Cap::Survivors, Cap::Security, Cap::Unjudged, Cap::Ignored] as $each) {
        $caps = $caps->over(CommentCaps::capping($each, 0));
    }

    $comment = Markdown::comment(Verdicts::failing(), CommentShows::unfolded()->over(CommentShows::of(caps: $caps)));

    expect($comment)->toContain('## mutation-gate: failed')
        ->and($comment)->not->toContain('### Survivors on changed lines')
        ->and($comment)->not->toContain('### Unjudged and flaky')
        ->and($comment)->not->toContain('### Ignored');
});

it('says what the run cost under no heading of its own where it is open, and folded under its title where it is not', function (): void {
    $verdict = Verdicts::named('accounted');
    $sections = Listed::of(Section::Costs);

    expect(Markdown::comment($verdict, CommentShows::unfolded()->over(CommentShows::of(sections: $sections))))
        ->toBe(sprintf("%s\n\n%s\n", Markdown::MARKER, CostText::of($verdict)))
        ->and(Markdown::comment($verdict, CommentShows::of(sections: $sections, open: Listed::of(Section::Verdict))))
        ->toBe(sprintf("%s\n\n<details><summary>What the run cost</summary>\n\n%s\n\n</details>\n", Markdown::MARKER, CostText::of($verdict)));
});

it('says why the run cannot judge under the verdict only where comment.sections leaves out the problems', function (): void {
    $verdict = Verdicts::named('cannot judge');
    $alone = Markdown::comment($verdict, CommentShows::unfolded()->over(CommentShows::of(sections: Listed::of(Section::Verdict))));
    $both = Markdown::comment($verdict, CommentShows::unfolded()->over(CommentShows::of(sections: Listed::of(Section::Verdict, Section::Problems))));

    expect($alone)->toStartWith(sprintf("%s\n\n## mutation-gate: cannot-judge\n", Markdown::MARKER))
        ->and($alone)->toEndWith(sprintf("### Cannot judge\n\n- %s\n", Verdicts::UNJUDGED))
        ->and(substr_count($both, '### Cannot judge'))->toBe(1)
        ->and($both)->toContain(sprintf("### Cannot judge\n\n- %s\n\n### Failures", Verdicts::UNJUDGED));
});

it('writes the trees and everything that went wrong in the step summary, in order', function () use ($run): void {
    $summary = Markdown::summary(Verdicts::named('cannot judge'), $run, SavingsWindow::standard(), Verdicts::clockNow());

    expect($summary)->toContain('| Tree | Floor | Score | Against the base | Result |')
        ->and($summary)->toContain(sprintf("### Cannot judge\n\n- %s\n\n### Failures\n\n- The ignore of 3f9a1c2b7d04 matched no mutant. Remove it.", Verdicts::UNJUDGED))
        ->and($summary)->toContain('### Warnings');
});

it('writes the floors that can rise in the step summary, and nothing of a run with no obstacle', function () use ($run): void {
    $summary = Markdown::summary(Verdicts::passing(), $run, SavingsWindow::standard(), Verdicts::clockNow());

    expect($summary)->toContain("### Floors that can rise\n\n- <code>src</code> to 100.00%")
        ->and($summary)->not->toContain('### Cannot judge')
        ->and($summary)->not->toContain('### Failures')
        ->and($summary)->not->toContain('### Warnings');
});

it('says what to try under a survivor wherever every part of an entry shows', function (): void {
    $survivors = [...Overview::of(attemptedCommentVerdict())->survivors()];

    expect(implode("\n", MarkdownItems::details($survivors, 1, GateCommand::installed(), ItemShown::standard())))
        ->toContain('Try: use <code>$a</code> at 3.');
});

it('writes where the run\'s minutes went in the step summary of a run that reported them, and nothing of one that did not', function () use ($run): void {
    $verdict = Verdicts::failing();
    $reported = $verdict->withAccount($verdict->account()->withTimings(CostReports::timings()->withReport(CostReports::sample())));
    $cost = CostReportText::markdown(CostReports::sample());

    expect($cost)->not->toBe('')
        ->and(Markdown::summary($reported, $run, SavingsWindow::standard(), Verdicts::clockNow()))->toContain($cost)
        ->and(Markdown::summary($verdict, $run, SavingsWindow::standard(), Verdicts::clockNow()))->not->toContain($cost);
});
