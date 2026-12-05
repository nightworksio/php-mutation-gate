<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\GitHub\MergedLedgers;
use NightWorksIO\MutationGate\Adapter\GitHub\PassedPullRequests;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Change\CannotTell;
use NightWorksIO\MutationGate\Core\Change\Change;
use NightWorksIO\MutationGate\Core\Change\Changes;
use NightWorksIO\MutationGate\Core\Change\Looked;
use NightWorksIO\MutationGate\Core\Change\Revision;
use NightWorksIO\MutationGate\Core\Config\IdenticalReuse;
use NightWorksIO\MutationGate\Core\Config\OwnScopeTrust;
use NightWorksIO\MutationGate\Core\Config\Reuse;
use NightWorksIO\MutationGate\Core\File\Contents;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\File\Lines;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Proof\Ledger;
use NightWorksIO\MutationGate\Core\Proof\Passed;
use NightWorksIO\MutationGate\Core\Proof\Proof;
use NightWorksIO\MutationGate\Core\Proof\Proofs;
use NightWorksIO\MutationGate\Core\Proof\ReusablePass;
use NightWorksIO\MutationGate\Core\Proof\Run;
use NightWorksIO\MutationGate\Core\Proof\Scope;
use NightWorksIO\MutationGate\Core\Proof\ScopeRuns;
use NightWorksIO\MutationGate\Core\Proof\Unreadable;
use NightWorksIO\MutationGate\Core\Proof\UnreadReason;
use NightWorksIO\MutationGate\Port\ChangeSource;
use NightWorksIO\MutationGate\Port\Repository;
use NightWorksIO\MutationGate\Tests\Fakes\ChangeSourceFake;
use NightWorksIO\MutationGate\Tests\Fakes\ProofStoreFake;
use NightWorksIO\MutationGate\Tests\Fakes\RepositoryFake;
use NightWorksIO\MutationGate\Tests\Support\Checkout;
use NightWorksIO\MutationGate\Tests\Support\Flows;
use NightWorksIO\MutationGate\Tests\Support\Moment;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

// The run is a push of `head` to the default branch, whose last passing commit
// is `base`. The source underneath answers what is uncommitted when asked from
// `head`, and cannot tell when asked from anywhere else.

const PULL_REQUESTS_API = 'https://api.github.com/repos/octo/gate';

const PULL_REQUESTS_RUN = [
    'GITHUB_REPOSITORY' => 'octo/gate',
    'GITHUB_SHA' => 'head',
    'GITHUB_TOKEN' => 'secret',
];

/** The check-run the verdict reports under, as `ci.check` names it. */
const PULL_REQUESTS_CHECK = 'mutation / verdict';

$uncommitted = static fn(): Changes => Changes::of(Change::modified(Path::of('src/Money.php'), Lines::none()));

$source = static fn(): Checkout => Checkout::of(
    new ChangeSourceFake(
        Revision::ref('head'),
        Changes::of(Change::modified(Path::of('src/Money.php'), Lines::none())),
        ['base' => ['src/Money.php' => 'base'], Revision::workingTree()->name() => ['src/Money.php' => 'disk']],
    ),
    RepositoryFake::onMain(Revision::ref('head')),
);

/**
 * GitHub, answering these paths of the repository's API with these bodies,
 * and every other with a 404.
 *
 * @param array<mixed> $answers
 */
function answering(array $answers): MockHttpClient
{
    return new MockHttpClient(static fn(string $method, string $url): ResponseInterface => array_key_exists($url, $answers)
        ? new JsonMockResponse($answers[$url])
        : new MockResponse('{"message": "Not Found"}', ['http_code' => 404]));
}

/**
 * A completed check-run, as GitHub lists it, which GitHub Actions ran unless another app is named.
 *
 * @return array<string, mixed>
 */
function verdictRun(int $id, string $name, string $conclusion, string $app = 'github-actions'): array
{
    return ['id' => $id, 'name' => $name, 'conclusion' => $conclusion, 'app' => ['slug' => $app]];
}

/** Where GitHub lists the verdict's check-runs on a commit. */
function checkRuns(string $commit): string
{
    return sprintf('%s/commits/%s/check-runs?check_name=mutation%%20%%2F%%20verdict&status=completed', PULL_REQUESTS_API, $commit);
}

/**
 * The ledgers of pull requests numbered from one, each of which records its
 * head `pr-<commit>` as passed under the check, with none of its own proofs.
 *
 * @param list<string> $commits
 */
function passedLedgers(array $commits): ProofStoreFake
{
    $ledgers = new ProofStoreFake();

    foreach ($commits as $at => $commit) {
        $ledgers->write(
            Scope::pullRequest($at + 1),
            Ledger::empty()->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref(sprintf('pr-%s', $commit)), PULL_REQUESTS_CHECK, 0))),
        );
    }

    return $ledgers;
}

/**
 * GitHub's source over the other, reading pull requests' ledgers from this store, under `reuse.delta` unless told
 * otherwise, so a pull request's pass proves its commit.
 *
 * @param array<string, string> $environment
 */
function trusting(
    Checkout $source,
    MockHttpClient $github,
    ProofStoreFake $ledgers,
    array $environment = PULL_REQUESTS_RUN,
    bool $delta = true,
    OwnScopeTrust $ownScope = OwnScopeTrust::Reach,
    bool $forks = false,
    IdenticalReuse $identical = IdenticalReuse::On,
): ChangeSource&Repository {
    $over = PassedPullRequests::over($source, $github, $environment, PULL_REQUESTS_CHECK);

    return $over instanceof PassedPullRequests
        ? $over->trusting($ledgers, Reuse::of($identical, $forks, $ownScope, $delta))
        : $over;
}

/** A result of a unit, judged on the pull request's head. */
function mergedProof(string $unit): Proof
{
    return Proof::of(
        Digest::sha256Of(sprintf('%s at the head', $unit)),
        Path::of($unit),
        Flows::mutantsOf($unit),
        Run::of('github:pull', Moment::at('2026-09-30T09:00:00Z'), Digest::sha256Of('base')),
    );
}

/**
 * The ledgers of pull requests numbered from one, each recording its head `pr-<commit>` as passed, having taken
 * src/Held.php from its own scope, and holding a result of src/Money.php and of src/Held.php.
 *
 * @param list<string> $commits
 */
function ownScopeLedgers(array $commits): ProofStoreFake
{
    $ledgers = new ProofStoreFake();

    foreach ($commits as $at => $commit) {
        $passed = Passed::of(Revision::ref(sprintf('pr-%s', $commit)), PULL_REQUESTS_CHECK, 0)
            ->takingOwnScope(Paths::of(Path::of('src/Held.php')));
        $ledgers->write(
            Scope::pullRequest($at + 1),
            Ledger::empty()
                ->withProof(mergedProof('src/Money.php'))
                ->withProof(mergedProof('src/Held.php'))
                ->withRuns(ScopeRuns::none()->passing($passed)),
        );
    }

    return $ledgers;
}

/**
 * The units whose results a source carries onto the default branch's ledger.
 *
 * @return list<string>
 */
function carriedUnits(ChangeSource&Repository $source): array
{
    $carried = $source instanceof PassedPullRequests ? $source->mergedOnto(Ledger::empty()->withRuns(
        ScopeRuns::none()->passing(Passed::of(Revision::ref('base'), PULL_REQUESTS_CHECK, 0)),
    ))->carried() : Proofs::none();
    $units = array_map(static fn(Proof $proof): string => $proof->unit()->value(), [...$carried]);
    sort($units);

    return $units;
}

/**
 * The units whose results a source lends the default branch's ledger.
 *
 * @return list<string>
 */
function lentUnits(ChangeSource&Repository $source): array
{
    $lent = $source instanceof PassedPullRequests ? $source->mergedOnto(Ledger::empty()->withRuns(
        ScopeRuns::none()->passing(Passed::of(Revision::ref('base'), PULL_REQUESTS_CHECK, 0)),
    ))->lent() : Proofs::none();
    $units = array_map(static fn(Proof $proof): string => $proof->unit()->value(), [...$lent]);
    sort($units);

    return $units;
}

/**
 * The second pull request, merged into this branch of this repository, whose default branch is this one.
 *
 * @return array<string, mixed>
 */
function mergedInto(string $branch, string $repository, string $defaultBranch): array
{
    return [
        'number' => 2,
        'merged_at' => '2026-09-30T10:00:00Z',
        'head' => ['sha' => 'pr-two', 'repo' => ['full_name' => $repository]],
        'base' => ['ref' => $branch, 'repo' => ['full_name' => $repository, 'default_branch' => $defaultBranch]],
    ];
}

/**
 * What GitHub says of commits each of which is the tree of a merged pull
 * request whose verdict passed on its head, from this repository, or from
 * one that is gone where the name is empty.
 *
 * @param  list<string>         $commits
 * @return array<string, mixed>
 */
function provedCommits(array $commits, int $total = -1, string $from = 'octo/gate'): array
{
    $answers = [sprintf('%s/compare/base...head', PULL_REQUESTS_API) => [
        'total_commits' => $total === -1 ? count($commits) : $total,
        'commits' => array_map(static fn(string $commit): array => ['sha' => $commit, 'commit' => ['tree' => ['sha' => sprintf('tree-%s', $commit)]]], $commits),
    ]];

    foreach ($commits as $at => $commit) {
        $answers[sprintf('%s/commits/%s/pulls', PULL_REQUESTS_API, $commit)] = [[
            'number' => $at + 1,
            'merged_at' => '2026-09-30T10:00:00Z',
            'head' => ['sha' => sprintf('pr-%s', $commit), 'repo' => $from === '' ? null : ['full_name' => $from]],
            'base' => ['ref' => 'main', 'repo' => ['full_name' => 'octo/gate', 'default_branch' => 'main']],
        ]];
        $answers[sprintf('%s/git/commits/pr-%s', PULL_REQUESTS_API, $commit)] = ['tree' => ['sha' => sprintf('tree-%s', $commit)]];
        $answers[checkRuns(sprintf('pr-%s', $commit))] = [
            'check_runs' => [verdictRun(1, PULL_REQUESTS_CHECK, 'success'), verdictRun(2, 'lint', 'failure')],
        ];
    }

    return $answers;
}

it('reads only what is uncommitted when every commit since the base is the tree of a pull request whose run passed', function () use ($source, $uncommitted): void {
    $proved = trusting($source(), answering(provedCommits(['one', 'two'])), passedLedgers(['one', 'two']));

    expect($proved->changesSince(Revision::ref('base')))->toEqual($uncommitted());
});

it('asks GitHub to compare a base and a head whose names it has to have encoded', function () use ($uncommitted): void {
    $source = Checkout::of(
        new ChangeSourceFake(
            Revision::ref('head#2'),
            $uncommitted(),
            ['base#1' => ['src/Money.php' => 'base'], Revision::workingTree()->name() => ['src/Money.php' => 'disk']],
        ),
        RepositoryFake::onMain(Revision::ref('head#2')),
    );
    $answers = provedCommits(['one']);
    $answers[sprintf('%s/compare/base%%231...head%%232', PULL_REQUESTS_API)] = $answers[sprintf('%s/compare/base...head', PULL_REQUESTS_API)];
    $proved = trusting($source, answering($answers), passedLedgers(['one']), [...PULL_REQUESTS_RUN, 'GITHUB_SHA' => 'head#2']);

    expect($proved->changesSince(Revision::ref('base#1')))->toEqual($uncommitted());
});

it('takes the latest run of the check, wherever GitHub lists it, over an earlier one that failed and any other check', function () use ($source, $uncommitted): void {
    $rerun = [
        ...provedCommits(['one']),
        checkRuns('pr-one') => ['check_runs' => [
            verdictRun(5, PULL_REQUESTS_CHECK, 'success'),
            verdictRun(3, PULL_REQUESTS_CHECK, 'failure'),
            verdictRun(9, 'lint', 'failure'),
        ]],
    ];

    expect(trusting($source(), answering($rerun), passedLedgers(['one']))->changesSince(Revision::ref('base')))
        ->toEqual($uncommitted());
});

it('proves nothing, and asks GitHub nothing, without the pull requests\' ledgers to read', function () use ($source): void {
    $github = answering(provedCommits(['one']));
    $untrusted = PassedPullRequests::over($source(), $github, PULL_REQUESTS_RUN, PULL_REQUESTS_CHECK);

    expect($untrusted->changesSince(Revision::ref('base')))
        ->toEqual(CannotTell::because('base is not a revision this repository has.'))
        ->and($github->getRequestsCount())->toBe(0);
});

it('reads only what is uncommitted when the base is the head', function () use ($source, $uncommitted): void {
    $proved = trusting($source(), answering(provedCommits([])), passedLedgers([]));

    expect($proved->changesSince(Revision::ref('base')))->toEqual($uncommitted());
});

it('asks about twenty commits, and no more', function (int $commits, bool $proved) use ($source): void {
    $names = array_map(static fn(int $commit): string => sprintf('c%d', $commit), range(1, $commits));
    $changes = trusting($source(), answering(provedCommits($names)), passedLedgers($names))->changesSince(Revision::ref('base'));

    expect($changes instanceof Changes)->toBe($proved);
})->with([
    'twenty' => [20, true],
    'twenty-one' => [21, false],
]);

/**
 * What GitHub says of the commits `one` and `two`, spoilt in one way that
 * leaves a commit unproved.
 *
 * @param  array<string, mixed> $answers
 * @return array<string, mixed>
 */
function spoilt(string $how, array $answers): array
{
    return match ($how) {
        'GitHub cannot compare' => array_diff_key($answers, [sprintf('%s/compare/base...head', PULL_REQUESTS_API) => true]),
        'the count does not add up' => [...$answers, ...provedCommits(['one', 'two'], 3)],
        'no pull request is known' => array_diff_key($answers, [sprintf('%s/commits/two/pulls', PULL_REQUESTS_API) => true]),
        'the pull request was not merged' => [...$answers, sprintf('%s/commits/two/pulls', PULL_REQUESTS_API) => [[...mergedInto('main', 'octo/gate', 'main'), 'merged_at' => null]]],
        'the pull request says nothing of a merge' => [...$answers, sprintf('%s/commits/two/pulls', PULL_REQUESTS_API) => [array_diff_key(mergedInto('main', 'octo/gate', 'main'), ['merged_at' => true])]],
        'its head is another tree' => [...$answers, sprintf('%s/git/commits/pr-two', PULL_REQUESTS_API) => ['tree' => ['sha' => 'tree-other']]],
        'its head cannot be read' => array_diff_key($answers, [sprintf('%s/git/commits/pr-two', PULL_REQUESTS_API) => true]),
        'no check-run is known' => array_diff_key($answers, [checkRuns('pr-two') => true]),
        'the check failed' => [...$answers, checkRuns('pr-two') => [
            'check_runs' => [verdictRun(1, 'lint', 'success'), verdictRun(2, PULL_REQUESTS_CHECK, 'failure')],
        ]],
        'a later run of the check failed' => [...$answers, checkRuns('pr-two') => [
            'check_runs' => [verdictRun(3, PULL_REQUESTS_CHECK, 'failure'), verdictRun(2, PULL_REQUESTS_CHECK, 'success')],
        ]],
        'the run of the check has no id' => [...$answers, checkRuns('pr-two') => [
            'check_runs' => [['name' => PULL_REQUESTS_CHECK, 'conclusion' => 'success', 'app' => ['slug' => 'github-actions']]],
        ]],
        'another app ran the check' => [...$answers, checkRuns('pr-two') => [
            'check_runs' => [verdictRun(2, PULL_REQUESTS_CHECK, 'success', app: 'checks-writer')],
        ]],
        'the pull request has no number' => [...$answers, sprintf('%s/commits/two/pulls', PULL_REQUESTS_API) => [['merged_at' => '2026-09-30T10:00:00Z', 'head' => ['sha' => 'pr-two']]]],
        'it was merged into another branch' => [...$answers, sprintf('%s/commits/two/pulls', PULL_REQUESTS_API) => [mergedInto('feature', 'octo/gate', 'main')]],
        'it was merged into another repository\'s default branch' => [...$answers, sprintf('%s/commits/two/pulls', PULL_REQUESTS_API) => [mergedInto('main', 'mallory/gate', 'main')]],
        'it names no base' => [...$answers, sprintf('%s/commits/two/pulls', PULL_REQUESTS_API) => [mergedInto('', 'octo/gate', '')]],
        'the commit names no tree' => [
            ...$answers,
            sprintf('%s/compare/base...head', PULL_REQUESTS_API) => ['total_commits' => 1, 'commits' => [['sha' => 'one', 'commit' => []]]],
            sprintf('%s/git/commits/pr-one', PULL_REQUESTS_API) => ['tree' => []],
        ],
        default => $answers,
    };
}

it('reads everything since the base when a commit cannot be proved', function (string $how) use ($source): void {
    $changes = trusting($source(), answering(spoilt($how, provedCommits(['one', 'two']))), passedLedgers(['one', 'two']))
        ->changesSince(Revision::ref('base'));

    expect($changes)->toEqual(CannotTell::because('base is not a revision this repository has.'));
})->with([
    'GitHub cannot compare',
    'the count does not add up',
    'no pull request is known',
    'the pull request was not merged',
    'the pull request says nothing of a merge',
    'its head is another tree',
    'its head cannot be read',
    'no check-run is known',
    'the check failed',
    'a later run of the check failed',
    'the run of the check has no id',
    'another app ran the check',
    'the pull request has no number',
    'it was merged into another branch',
    'it was merged into another repository\'s default branch',
    'it names no base',
    'the commit names no tree',
]);

it('reads everything since the base when a pull request\'s ledger does not vouch for its head', function (Ledger $ledger) use ($source): void {
    $ledgers = passedLedgers(['one', 'two']);
    $ledgers->write(Scope::pullRequest(2), $ledger);

    expect(trusting($source(), answering(provedCommits(['one', 'two'])), $ledgers)->changesSince(Revision::ref('base')))
        ->toEqual(CannotTell::because('base is not a revision this repository has.'));
})->with([
    'no pass recorded' => [fn(): Ledger => Ledger::empty()],
    'another head passed' => [fn(): Ledger => Ledger::empty()->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('pr-other'), PULL_REQUESTS_CHECK, 0)))],
    'another check passed' => [fn(): Ledger => Ledger::empty()->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('pr-two'), 'lint', 0)))],
    'its own proofs were used' => [fn(): Ledger => Ledger::empty()->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('pr-two'), PULL_REQUESTS_CHECK, 1)))],
    'its own coverage map was measured against' => [
        fn(): Ledger => Ledger::empty()->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('pr-two'), PULL_REQUESTS_CHECK, 0)->onOwnScopeCoverage())),
    ],
]);

it('reads everything since the base when a pull request has no number, whatever a ledger of number 0 says', function () use ($source): void {
    $ledgers = passedLedgers(['one', 'two']);
    $ledgers->write(Scope::pullRequest(0), Ledger::empty()->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('pr-two'), PULL_REQUESTS_CHECK, 0))));
    $answers = [
        ...provedCommits(['one', 'two']),
        sprintf('%s/commits/two/pulls', PULL_REQUESTS_API) => [array_diff_key(mergedInto('main', 'octo/gate', 'main'), ['number' => true])],
    ];

    expect(trusting($source(), answering($answers), $ledgers)->changesSince(Revision::ref('base')))
        ->toEqual(CannotTell::because('base is not a revision this repository has.'));
});

it('reads everything since the base when the pull requests\' ledgers cannot be read', function () use ($source): void {
    $ledgers = ProofStoreFake::unreadable(
        Unreadable::because(UnreadReason::TimedOut, 'https://ledgers.example.com', 'no answer came in time'),
    );

    expect(trusting($source(), answering(provedCommits(['one', 'two'])), $ledgers)->changesSince(Revision::ref('base')))
        ->toEqual(CannotTell::because('base is not a revision this repository has.'));
});

it('asks GitHub where GITHUB_API_URL says, with GITHUB_TOKEN', function () use ($source, $uncommitted): void {
    $response = new JsonMockResponse(['total_commits' => 0, 'commits' => []]);
    $run = [...PULL_REQUESTS_RUN, 'GITHUB_API_URL' => 'https://github.example/api/v3'];

    $changes = trusting($source(), new MockHttpClient($response), passedLedgers([]), $run)->changesSince(Revision::ref('base'));

    expect($changes)->toEqual($uncommitted())
        ->and($response->getRequestUrl())->toBe('https://github.example/api/v3/repos/octo/gate/compare/base...head')
        ->and($response->getRequestOptions()['headers'])->toContain('Authorization: Bearer secret');
});

it('is the source underneath where the environment lacks what names a run', function (string $name) use ($source): void {
    $underneath = $source();
    $environment = array_diff_key(PULL_REQUESTS_RUN, [$name => true]);

    expect(PassedPullRequests::over($underneath, answering([]), $environment, PULL_REQUESTS_CHECK))->toBe($underneath);
})->with(['GITHUB_REPOSITORY', 'GITHUB_SHA']);

it('is the source underneath where the environment names no run', function (string $name, string $value) use ($source): void {
    $underneath = $source();
    $environment = [...PULL_REQUESTS_RUN, $name => $value];

    expect(PassedPullRequests::over($underneath, answering([]), $environment, PULL_REQUESTS_CHECK))->toBe($underneath);
})->with([
    'an empty repository' => ['GITHUB_REPOSITORY', ''],
    'an empty commit' => ['GITHUB_SHA', ''],
]);

it('is the source underneath where no check names the verdict', function () use ($source): void {
    $underneath = $source();

    expect(PassedPullRequests::over($underneath, answering([]), PULL_REQUESTS_RUN, ''))->toBe($underneath);
});

it('asks GitHub at its own address with no token where the environment names neither', function () use ($source): void {
    $response = new JsonMockResponse(['total_commits' => 0, 'commits' => []]);
    $run = array_diff_key(PULL_REQUESTS_RUN, ['GITHUB_TOKEN' => true]);

    trusting($source(), new MockHttpClient($response), passedLedgers([]), $run)->changesSince(Revision::ref('base'));

    expect($response->getRequestUrl())->toBe('https://api.github.com/repos/octo/gate/compare/base...head')
        ->and($response->getRequestOptions()['headers'])->not->toContain('Authorization: Bearer secret');
});

it('is a source of its own where the environment names the run', function () use ($source): void {
    expect(PassedPullRequests::over($source(), answering([]), PULL_REQUESTS_RUN, PULL_REQUESTS_CHECK))
        ->toBeInstanceOf(PassedPullRequests::class);
});

it('reads files, fingerprints and the files it lists from the source underneath', function () use ($source): void {
    $proved = trusting($source(), answering([]), passedLedgers([]));

    expect($proved->fileAt(Path::of('src/Money.php'), Revision::ref('base')))->toEqual(Contents::of('base'))
        ->and($proved->filesAt(Paths::of(Path::of('src/Money.php')), Revision::ref('base')))->toEqual($source()->filesAt(Paths::of(Path::of('src/Money.php')), Revision::ref('base')))
        ->and($proved->fingerprints())->toEqual($source()->fingerprints())
        ->and($proved->listed(Paths::of(Path::of('src'))))->toEqual($source()->listed(Paths::of(Path::of('src'))))
        ->and($proved->listed(Paths::of(Path::of('src'))))->not->toEqual(Paths::none())
        ->and($proved->lookedSince(Looked::none()))->toEqual($source()->lookedSince(Looked::none()));
});

it('says where the checkout stands as the source underneath says', function (): void {
    $underneath = Checkout::of(ChangeSourceFake::ofTheFixture(), RepositoryFake::detachedAt(Revision::ref('5eeca8f')));
    $proved = trusting($underneath, answering([]), passedLedgers([]));

    expect($proved->head())->toEqual(Revision::ref('5eeca8f'))
        ->and($proved->branch())->toEqual($underneath->branch())
        ->and($proved->defaultBranch())->toEqual($underneath->defaultBranch());
});

/** A merge group's run, built for the first pull request on the commit `base`, at its head commit `head`. */
const PULL_REQUESTS_GROUP = [
    ...PULL_REQUESTS_RUN,
    'GITHUB_EVENT_NAME' => 'merge_group',
    'GITHUB_REF' => 'refs/heads/gh-readonly-queue/main/pr-1-85c329847be78b0a7192b7c949beca23d38ca32f',
];

/**
 * What GitHub says of a merge group whose head holds the tree of its pull request's head `pr-one`, into the default
 * branch, whose verdict passed there.
 *
 * @return array<string, mixed>
 */
function provedGroup(): array
{
    return [
        sprintf('%s/pulls/1', PULL_REQUESTS_API) => [
            'number' => 1,
            'head' => ['sha' => 'pr-one', 'repo' => ['full_name' => 'octo/gate']],
            'base' => ['ref' => 'main', 'repo' => ['full_name' => 'octo/gate', 'default_branch' => 'main']],
        ],
        sprintf('%s/git/commits/head', PULL_REQUESTS_API) => ['tree' => ['sha' => 'tree-group']],
        sprintf('%s/git/commits/pr-one', PULL_REQUESTS_API) => ['tree' => ['sha' => 'tree-group']],
        checkRuns('pr-one') => ['check_runs' => [verdictRun(1, PULL_REQUESTS_CHECK, 'success')]],
    ];
}

it('reads only what is uncommitted on a merge group whose head is the tree of its pull request, whose run passed', function () use ($source, $uncommitted): void {
    $proved = trusting($source(), answering(provedGroup()), passedLedgers(['one']), PULL_REQUESTS_GROUP);

    expect($proved->changesSince(Revision::ref('base')))->toEqual($uncommitted());
});

it('asks GitHub for a merge group\'s head by a name it has to have encoded', function () use ($uncommitted): void {
    $source = Checkout::of(
        new ChangeSourceFake(
            Revision::ref('head#2'),
            $uncommitted(),
            ['base' => ['src/Money.php' => 'base'], Revision::workingTree()->name() => ['src/Money.php' => 'disk']],
        ),
        RepositoryFake::onMain(Revision::ref('head#2')),
    );
    $answers = provedGroup();
    $answers[sprintf('%s/git/commits/head%%232', PULL_REQUESTS_API)] = $answers[sprintf('%s/git/commits/head', PULL_REQUESTS_API)];
    $proved = trusting($source, answering($answers), passedLedgers(['one']), [...PULL_REQUESTS_GROUP, 'GITHUB_SHA' => 'head#2']);

    expect($proved->changesSince(Revision::ref('base')))->toEqual($uncommitted());
});

it('judges a merge group from its base when its pull request does not vouch for its head', function (string $how) use ($source): void {
    $answers = provedGroup();
    $answers = match ($how) {
        'its head is another tree' => [...$answers, sprintf('%s/git/commits/pr-one', PULL_REQUESTS_API) => ['tree' => ['sha' => 'tree-other']]],
        'the group\'s head cannot be read' => array_diff_key($answers, [sprintf('%s/git/commits/head', PULL_REQUESTS_API) => true]),
        'the pull request cannot be read' => array_diff_key($answers, [sprintf('%s/pulls/1', PULL_REQUESTS_API) => true]),
        'the check failed' => [...$answers, checkRuns('pr-one') => ['check_runs' => [verdictRun(1, PULL_REQUESTS_CHECK, 'failure')]]],
        'neither head names a tree' => [
            ...$answers,
            sprintf('%s/git/commits/head', PULL_REQUESTS_API) => ['tree' => []],
            sprintf('%s/git/commits/pr-one', PULL_REQUESTS_API) => ['tree' => []],
        ],
        'it is into another branch' => [...$answers, sprintf('%s/pulls/1', PULL_REQUESTS_API) => [
            'number' => 1,
            'head' => ['sha' => 'pr-one'],
            'base' => ['ref' => 'feature', 'repo' => ['full_name' => 'octo/gate', 'default_branch' => 'main']],
        ]],
        default => $answers,
    };

    expect(trusting($source(), answering($answers), passedLedgers(['one']), PULL_REQUESTS_GROUP)->changesSince(Revision::ref('base')))
        ->toEqual(CannotTell::because('base is not a revision this repository has.'));
})->with([
    'its head is another tree',
    'the group\'s head cannot be read',
    'the pull request cannot be read',
    'the check failed',
    'neither head names a tree',
    'it is into another branch',
]);

it('judges a merge group from its base, asking GitHub nothing, without its pull request\'s ledger to read', function () use ($source): void {
    $github = answering(provedGroup());
    $untrusted = PassedPullRequests::over($source(), $github, PULL_REQUESTS_GROUP, PULL_REQUESTS_CHECK);

    expect($untrusted->changesSince(Revision::ref('base')))
        ->toEqual(CannotTell::because('base is not a revision this repository has.'))
        ->and($github->getRequestsCount())->toBe(0);
});

it('judges a merge group from its base where its pull request\'s ledger records another head, or its own proofs', function (Ledger $ledger) use ($source): void {
    $ledgers = new ProofStoreFake();
    $ledgers->write(Scope::pullRequest(1), $ledger);

    expect(trusting($source(), answering(provedGroup()), $ledgers, PULL_REQUESTS_GROUP)->changesSince(Revision::ref('base')))
        ->toEqual(CannotTell::because('base is not a revision this repository has.'));
})->with([
    'another head passed' => [fn(): Ledger => Ledger::empty()->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('pr-other'), PULL_REQUESTS_CHECK, 0)))],
    'its own proofs were used' => [fn(): Ledger => Ledger::empty()->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('pr-one'), PULL_REQUESTS_CHECK, 2)))],
]);

it('reads a merge queue\'s branch as a merge group only on a merge_group event', function () use ($source): void {
    $github = answering(provedGroup());
    $pushed = trusting($source(), $github, passedLedgers(['one']), [...PULL_REQUESTS_GROUP, 'GITHUB_EVENT_NAME' => 'push']);

    expect($pushed->changesSince(Revision::ref('base')))->toEqual(CannotTell::because('base is not a revision this repository has.'));
});

/**
 * What GitHub says of a pushed range of one commit, `group`, on which a check suite of GitHub Actions ran on this
 * branch, whose verdict concluded so.
 *
 * @return array<string, mixed>
 */
function queuedCommit(string $branch, string $conclusion, string $app = 'github-actions'): array
{
    return [
        sprintf('%s/compare/base...head', PULL_REQUESTS_API) => [
            'total_commits' => 1,
            'commits' => [['sha' => 'group', 'commit' => ['tree' => ['sha' => 'tree-group']]]],
        ],
        sprintf('%s/commits/group/check-suites?per_page=100', PULL_REQUESTS_API) => ['check_suites' => [
            ['id' => 9, 'app' => ['slug' => $app], 'head_branch' => $branch],
            ['id' => 4, 'app' => ['slug' => 'github-actions'], 'head_branch' => 'main'],
        ]],
        checkRuns('group') => ['check_runs' => [
            [...verdictRun(5, PULL_REQUESTS_CHECK, $conclusion), 'check_suite' => ['id' => 9]],
            [...verdictRun(3, PULL_REQUESTS_CHECK, 'failure'), 'check_suite' => ['id' => 4]],
            [...verdictRun(8, PULL_REQUESTS_CHECK, 'failure'), 'check_suite' => ['id' => 4]],
        ]],
    ];
}

it('reads only what is uncommitted after a push of a commit a merge group\'s run passed on', function () use ($source, $uncommitted): void {
    $proved = trusting($source(), answering(queuedCommit('gh-readonly-queue/main/pr-1-85c329847be78b0a7192b7c949beca23d38ca32f', 'success')), passedLedgers([]));

    expect($proved->changesSince(Revision::ref('base')))->toEqual($uncommitted());
});

it('reads only what is uncommitted after a push of a commit a merge group\'s run passed on, whichever of its queue\'s suites ran it', function () use ($source, $uncommitted): void {
    $queue = 'gh-readonly-queue/main/pr-1-85c329847be78b0a7192b7c949beca23d38ca32f';
    $answers = queuedCommit($queue, 'success');
    $answers[sprintf('%s/commits/group/check-suites?per_page=100', PULL_REQUESTS_API)] = ['check_suites' => [
        ['id' => 9, 'app' => ['slug' => 'github-actions'], 'head_branch' => $queue],
        ['id' => 6, 'app' => ['slug' => 'github-actions'], 'head_branch' => 'gh-readonly-queue/main/pr-2-85c329847be78b0a7192b7c949beca23d38ca32f'],
    ]];

    expect(trusting($source(), answering($answers), passedLedgers([]))->changesSince(Revision::ref('base')))->toEqual($uncommitted());
});

it('reads everything since the base after a push of a commit no passing merge group\'s run vouches for', function (string $how) use ($source): void {
    $queue = 'gh-readonly-queue/main/pr-1-85c329847be78b0a7192b7c949beca23d38ca32f';
    $answers = match ($how) {
        'the group\'s verdict failed' => queuedCommit($queue, 'failure'),
        'the suite is on another branch' => queuedCommit('feature', 'success'),
        'another app ran the suite' => queuedCommit($queue, 'success', 'checks-writer'),
        default => array_diff_key(
            queuedCommit($queue, 'success'),
            [sprintf('%s/commits/group/check-suites?per_page=100', PULL_REQUESTS_API) => true],
        ),
    };

    expect(trusting($source(), answering($answers), passedLedgers([]))->changesSince(Revision::ref('base')))
        ->toEqual(CannotTell::because('base is not a revision this repository has.'));
})->with([
    'the group\'s verdict failed',
    'the suite is on another branch',
    'another app ran the suite',
    'no suite is known',
]);

it('reads every commit since the base whole past plan.provingRange', function () use ($source): void {
    $over = PassedPullRequests::over($source(), answering(provedCommits(['one', 'two'])), PULL_REQUESTS_RUN, PULL_REQUESTS_CHECK, 1);
    $proved = $over instanceof PassedPullRequests ? $over->trusting(passedLedgers(['one', 'two']), Reuse::of(delta: true)) : $over;

    expect($proved->changesSince(Revision::ref('base')))->toEqual($source()->changesSince(Revision::ref('base')));
});

it('takes a pass that took results from its own scope as reuse.ownScopeProofs says', function (OwnScopeTrust $ownScope, bool $proved, array $carried) use ($source, $uncommitted): void {
    $merged = trusting($source(), answering(provedCommits(['one'])), ownScopeLedgers(['one']), ownScope: $ownScope);

    expect($merged->changesSince(Revision::ref('base')))->toEqual($proved ? $uncommitted() : CannotTell::because('base is not a revision this repository has.'))
        ->and(carriedUnits($merged))->toBe($carried);
})->with([
    'reach, carrying all but what it took from its own scope' => [OwnScopeTrust::Reach, true, ['src/Money.php']],
    'refuse, proving nothing' => [OwnScopeTrust::Refuse, false, []],
    'trust, carrying all' => [OwnScopeTrust::Trust, true, ['src/Held.php', 'src/Money.php']],
]);

it('reaches under reach a pass that took own-scope results without listing them, nor one measured on its own map', function (Passed $passed) use ($source): void {
    $ledgers = new ProofStoreFake();
    $ledgers->write(Scope::pullRequest(1), Ledger::empty()->withProof(mergedProof('src/Money.php'))->withRuns(ScopeRuns::none()->passing($passed)));
    $merged = trusting($source(), answering(provedCommits(['one'])), $ledgers);

    expect($merged->changesSince(Revision::ref('base')))->toEqual(CannotTell::because('base is not a revision this repository has.'))
        ->and(carriedUnits($merged))->toBe([]);
})->with([
    'unlisted' => [fn(): Passed => Passed::of(Revision::ref('pr-one'), PULL_REQUESTS_CHECK, 2)],
    'measured on its own map' => [fn(): Passed => Passed::of(Revision::ref('pr-one'), PULL_REQUESTS_CHECK, 0)->onOwnScopeCoverage()],
]);

it('reads under delta the change from the judged head of a pull request whose landed tree differs', function () use ($uncommitted): void {
    $fromHead = Changes::of(Change::modified(Path::of('src/Held.php'), Lines::none()));
    $source = Checkout::of(
        new ChangeSourceFake(Revision::ref('head'), $uncommitted(), [])->changedFrom(Revision::ref('pr-one'), $fromHead),
        RepositoryFake::onMain(Revision::ref('head')),
    );
    $answers = [...provedCommits(['one']), sprintf('%s/git/commits/pr-one', PULL_REQUESTS_API) => ['tree' => ['sha' => 'tree-other']]];

    $tree = trusting($source, answering($answers), passedLedgers(['one']), delta: false);
    $delta = trusting($source, answering($answers), passedLedgers(['one']));

    expect($tree->changesSince(Revision::ref('base')))->toEqual(CannotTell::because('base is not a revision this repository has.'))
        ->and($delta->changesSince(Revision::ref('base')))->toEqual($fromHead);
});

it('reads under delta everything since the base where the judged head cannot be read', function () use ($source): void {
    $answers = [...provedCommits(['one']), sprintf('%s/git/commits/pr-one', PULL_REQUESTS_API) => ['tree' => ['sha' => 'tree-other']]];

    expect(trusting($source(), answering($answers), passedLedgers(['one']))->changesSince(Revision::ref('base')))
        ->toEqual(CannotTell::because('base is not a revision this repository has.'));
});

it('asks GitHub once a base, whatever reads the range', function () use ($source): void {
    $github = answering(provedCommits(['one']));
    $merged = trusting($source(), $github, ownScopeLedgers(['one']));

    $merged->changesSince(Revision::ref('base'));
    $asked = $github->getRequestsCount();
    carriedUnits($merged);

    expect($github->getRequestsCount())->toBe($asked);
});

it('carries nothing where the range is not proved', function () use ($source): void {
    $merged = trusting($source(), answering(spoilt('the check failed', provedCommits(['one', 'two']))), ownScopeLedgers(['one', 'two']));

    expect(carriedUnits($merged))->toBe([]);
});

it('lends the default branch a merged pull request\'s results, proving nothing, without reuse.delta', function () use ($source): void {
    $merged = trusting($source(), answering(provedCommits(['one'])), ownScopeLedgers(['one']), delta: false);

    expect($merged->changesSince(Revision::ref('base')))->toEqual(CannotTell::because('base is not a revision this repository has.'))
        ->and(carriedUnits($merged))->toBe([])
        ->and(lentUnits($merged))->toBe(['src/Money.php']);
});

it('lends what each passing pull request carries, where another commit of the range is not proved', function () use ($source): void {
    $merged = trusting($source(), answering(spoilt('the check failed', provedCommits(['one', 'two']))), ownScopeLedgers(['one', 'two']), delta: false);

    expect(lentUnits($merged))->toBe(['src/Money.php'])
        ->and(carriedUnits($merged))->toBe([]);
});

it('lends nothing where the range is proved, as it carries it', function () use ($source): void {
    $merged = trusting($source(), answering(provedCommits(['one'])), ownScopeLedgers(['one']));

    expect(lentUnits($merged))->toBe([])
        ->and(carriedUnits($merged))->toBe(['src/Money.php']);
});

it('takes nothing from a pull request whose head is in a fork, unless reuse.forks says', function (bool $forks, array $lent) use ($source): void {
    $merged = trusting($source(), answering(provedCommits(['one'], from: 'someone/gate')), ownScopeLedgers(['one']), delta: false, forks: $forks);

    expect(lentUnits($merged))->toBe($lent);
})->with([
    'forks off, as by default' => [false, []],
    'forks on' => [true, ['src/Money.php']],
]);

it('takes nothing from a pull request whose head repository is gone', function () use ($source): void {
    expect(lentUnits(trusting($source(), answering(provedCommits(['one'], from: '')), ownScopeLedgers(['one']), delta: false)))->toBe([]);
});

it('asks GitHub nothing where reuse.identical reuses nothing on the default branch', function (IdenticalReuse $identical) use ($source): void {
    $github = answering(provedCommits(['one']));
    $merged = trusting($source(), $github, ownScopeLedgers(['one']), identical: $identical);

    expect(lentUnits($merged))->toBe([])
        ->and(carriedUnits($merged))->toBe([])
        ->and($merged instanceof PassedPullRequests ? $merged->reusable() : [ReusablePass::class])->toBe([])
        ->and($github->getRequestsCount())->toBe(0);
})->with([IdenticalReuse::Off, IdenticalReuse::Pulls]);

/**
 * GitHub's word that the head lands the first pull request, merged into the default branch from this repository
 * unless another is named, or left unmerged where it says, whose verdict passed on its head `pr-one`.
 *
 * @return array<string, mixed>
 */
function landedHead(string $from = 'octo/gate', bool $merged = true): array
{
    return [
        sprintf('%s/commits/head/pulls', PULL_REQUESTS_API) => [[
            'number' => 1,
            'merged_at' => $merged ? '2026-09-30T10:00:00Z' : null,
            'head' => ['sha' => 'pr-one', 'repo' => ['full_name' => $from]],
            'base' => ['ref' => 'main', 'repo' => ['full_name' => 'octo/gate', 'default_branch' => 'main']],
        ]],
        checkRuns('pr-one') => ['check_runs' => [verdictRun(1, PULL_REQUESTS_CHECK, 'success')]],
    ];
}

/**
 * The passes a source says a run may reuse, by commit and where each was read.
 *
 * @return list<array{string, string}>
 */
function reusedPasses(ChangeSource&Repository $source): array
{
    return array_map(
        static fn(ReusablePass $pass): array => [$pass->passed()->commit()->name(), $pass->from()],
        $source instanceof PassedPullRequests ? $source->reusable() : [],
    );
}

it('offers the pass of the pull request the head lands for reuse, once', function () use ($source): void {
    $github = answering(landedHead());
    $merged = trusting($source(), $github, passedLedgers(['one']), delta: false);

    expect(reusedPasses($merged))->toBe([['pr-one', 'pull request #1']]);

    $asked = $github->getRequestsCount();

    expect(reusedPasses($merged))->toBe([['pr-one', 'pull request #1']])
        ->and($github->getRequestsCount())->toBe($asked);
});

it('offers no pass for reuse that took results from its own scope, unless reuse.ownScopeProofs trusts it', function (OwnScopeTrust $ownScope, array $offered) use ($source): void {
    expect(reusedPasses(trusting($source(), answering(landedHead()), ownScopeLedgers(['one']), delta: false, ownScope: $ownScope)))
        ->toBe($offered);
})->with([
    'reach' => [OwnScopeTrust::Reach, []],
    'refuse' => [OwnScopeTrust::Refuse, []],
    'trust' => [OwnScopeTrust::Trust, [['pr-one', 'pull request #1']]],
]);

it('offers no pass for reuse of a pull request from a fork, nor one whose verdict did not pass on its head', function (array $answers) use ($source): void {
    expect(reusedPasses(trusting($source(), answering($answers), passedLedgers(['one']), delta: false)))->toBe([]);
})->with([
    'from a fork' => [fn(): array => landedHead('someone/gate')],
    'its check failed' => [fn(): array => [...landedHead(), checkRuns('pr-one') => ['check_runs' => [verdictRun(1, PULL_REQUESTS_CHECK, 'failure')]]]],
    'not merged' => [fn(): array => landedHead(merged: false)],
]);

it('offers a merge group the pass of the pull request it was built for', function () use ($source): void {
    expect(reusedPasses(trusting($source(), answering(provedGroup()), passedLedgers(['one']), PULL_REQUESTS_GROUP, delta: false)))
        ->toBe([['pr-one', 'pull request #1']]);
});

/**
 * The units of the results a ledger holds, and of those it is lent.
 *
 * @return array{list<string>, list<string>}
 */
function heldAndLent(Ledger|Unreadable $ledger): array
{
    $units = static function (Proofs $proofs): array {
        $units = array_map(static fn(Proof $proof): string => $proof->unit()->value(), [...$proofs]);
        sort($units);

        return $units;
    };

    return $ledger instanceof Ledger ? [$units($ledger->proofs()), $units($ledger->proven()->lent())] : [[], []];
}

it('reads the default branch\'s ledger with what the merged pull requests carry or lend it, and every other ledger as it is kept', function () use ($source): void {
    $base = Ledger::empty()->withRuns(ScopeRuns::none()->passing(Passed::of(Revision::ref('base'), PULL_REQUESTS_CHECK, 0)));
    $carrying = trusting($source(), answering(provedCommits(['one'])), ownScopeLedgers(['one']));
    $lending = trusting($source(), answering(provedCommits(['one'])), ownScopeLedgers(['one']), delta: false);
    $default = $carrying->defaultBranch();
    assert($carrying instanceof PassedPullRequests && $lending instanceof PassedPullRequests && $default instanceof Scope);
    $other = Scope::pullRequest(7);
    $kept = new ProofStoreFake()->keeping($default, $base)->keeping($other, $base);

    expect(heldAndLent(MergedLedgers::over($kept, $carrying)->read($default)))->toBe([['src/Money.php'], []])
        ->and(heldAndLent(MergedLedgers::over($kept, $lending)->read($default)))->toBe([[], ['src/Money.php']])
        ->and(MergedLedgers::over($kept, $carrying)->read($other))->toEqual($base)
        ->and(MergedLedgers::over($kept, $lending)->read($other))->toEqual($base);
});

it('leaves a default branch\'s ledger that cannot be read unread, asking the pull requests nothing', function () use ($source): void {
    $carrying = trusting($source(), answering(provedCommits(['one'])), ownScopeLedgers(['one']));
    $default = $carrying->defaultBranch();
    assert($carrying instanceof PassedPullRequests && $default instanceof Scope);
    $unread = Unreadable::notRead('refs/heads/main', CannotJudge::because('The ledger cannot be read.'));

    expect(MergedLedgers::over(ProofStoreFake::unreadable($unread), $carrying)->read($default))->toBe($unread);
});

it('asks GitHub for no pull request\'s head where the commit names no tree to hold it to', function () use ($source): void {
    $github = answering(spoilt('the commit names no tree', provedCommits(['one'])));
    $merged = trusting($source(), $github, passedLedgers(['one']));

    $merged->changesSince(Revision::ref('base'));

    expect($github->getRequestsCount())->toBe(4);
});

it('asks GitHub about a merge group once, whoever asks what it proves again', function () use ($source): void {
    $github = answering(provedGroup());
    $group = trusting($source(), $github, passedLedgers(['one']), PULL_REQUESTS_GROUP);

    $group->changesSince(Revision::ref('base'));
    $asked = $github->getRequestsCount();
    $group->changesSince(Revision::ref('base'));
    carriedUnits($group);

    expect($asked)->toBeGreaterThan(0)
        ->and($github->getRequestsCount())->toBe($asked);
});
