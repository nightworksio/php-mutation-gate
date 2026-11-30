<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use NightWorksIO\MutationGate\Adapter\Azure\AzurePlan;
use NightWorksIO\MutationGate\Adapter\Azure\ContainerLedger;
use NightWorksIO\MutationGate\Adapter\Bitbucket\BitbucketPlan;
use NightWorksIO\MutationGate\Adapter\Bitbucket\CodeInsights;
use NightWorksIO\MutationGate\Adapter\Bitbucket\PullRequestComment as BitbucketComment;
use NightWorksIO\MutationGate\Adapter\Buildkite\BuildkitePlan;
use NightWorksIO\MutationGate\Adapter\CircleCi\CircleCiPlan;
use NightWorksIO\MutationGate\Adapter\Console\ConsoleReport;
use NightWorksIO\MutationGate\Adapter\Console\ProblemsReport;
use NightWorksIO\MutationGate\Adapter\Filesystem\BadgeDirectory;
use NightWorksIO\MutationGate\Adapter\Filesystem\CodeQualityReportFile;
use NightWorksIO\MutationGate\Adapter\Filesystem\DigestReportFile;
use NightWorksIO\MutationGate\Adapter\Filesystem\HtmlReportDirectory;
use NightWorksIO\MutationGate\Adapter\Filesystem\JsonReportFile;
use NightWorksIO\MutationGate\Adapter\Filesystem\JUnitReportFile;
use NightWorksIO\MutationGate\Adapter\Filesystem\KillMatrixFile;
use NightWorksIO\MutationGate\Adapter\Filesystem\LedgerDirectory;
use NightWorksIO\MutationGate\Adapter\Filesystem\MeasuredCosts;
use NightWorksIO\MutationGate\Adapter\Filesystem\PackageDirectory;
use NightWorksIO\MutationGate\Adapter\Filesystem\Resources;
use NightWorksIO\MutationGate\Adapter\Filesystem\SarifReportFile;
use NightWorksIO\MutationGate\Adapter\Filesystem\Shipped;
use NightWorksIO\MutationGate\Adapter\Filesystem\SonarReportFile;
use NightWorksIO\MutationGate\Adapter\Filesystem\StrykerReportFile;
use NightWorksIO\MutationGate\Adapter\Filesystem\TestsReportFile;
use NightWorksIO\MutationGate\Adapter\Gcs\BucketLedger as GcsBucket;
use NightWorksIO\MutationGate\Adapter\Git\Git;
use NightWorksIO\MutationGate\Adapter\GitHub\Annotations;
use NightWorksIO\MutationGate\Adapter\GitHub\GitHubPlan;
use NightWorksIO\MutationGate\Adapter\GitHub\PassedPullRequests;
use NightWorksIO\MutationGate\Adapter\GitHub\PullRequestComment;
use NightWorksIO\MutationGate\Adapter\GitHub\StepSummary;
use NightWorksIO\MutationGate\Adapter\GitLab\GitLabPlan;
use NightWorksIO\MutationGate\Adapter\GitLab\MergeRequestNote;
use NightWorksIO\MutationGate\Adapter\Http\PublicLedger;
use NightWorksIO\MutationGate\Adapter\Infection\Infection;
use NightWorksIO\MutationGate\Adapter\Jenkins\JenkinsPlan;
use NightWorksIO\MutationGate\Adapter\Json\JsonConfig;
use NightWorksIO\MutationGate\Adapter\Json\JsonPlan;
use NightWorksIO\MutationGate\Adapter\Mago\Mago;
use NightWorksIO\MutationGate\Adapter\Native\NativeRunner;
use NightWorksIO\MutationGate\Adapter\Native\PestPlacements;
use NightWorksIO\MutationGate\Adapter\Neon\NeonConfig;
use NightWorksIO\MutationGate\Adapter\Opcache\PrintedDeclarations;
use NightWorksIO\MutationGate\Adapter\Outbreak\Outbreak;
use NightWorksIO\MutationGate\Adapter\Outbreak\ShippedExtension;
use NightWorksIO\MutationGate\Adapter\Pest\PestOptions;
use NightWorksIO\MutationGate\Adapter\Php\PhpConfig;
use NightWorksIO\MutationGate\Adapter\PhpStan\PhpStan;
use NightWorksIO\MutationGate\Adapter\Process\ErrorOutputLog;
use NightWorksIO\MutationGate\Adapter\Process\KeptLog;
use NightWorksIO\MutationGate\Adapter\Process\LocalProcesses;
use NightWorksIO\MutationGate\Adapter\Process\Saying;
use NightWorksIO\MutationGate\Adapter\Project\AutoloadTrees;
use NightWorksIO\MutationGate\Adapter\Project\PhpUnitTrees;
use NightWorksIO\MutationGate\Adapter\Psalm\Psalm;
use NightWorksIO\MutationGate\Adapter\Runtime\CapDirectory;
use NightWorksIO\MutationGate\Adapter\Runtime\SystemGauge;
use NightWorksIO\MutationGate\Adapter\S3\BucketLedger;
use NightWorksIO\MutationGate\Adapter\Serve\ServedProgress;
use NightWorksIO\MutationGate\Adapter\Yaml\YamlConfig;
use NightWorksIO\MutationGate\Cli\ComposerVendor;
use NightWorksIO\MutationGate\Cli\Config\Chosen;
use NightWorksIO\MutationGate\Cli\FirstParty;
use NightWorksIO\MutationGate\Cli\PestPlugin;
use NightWorksIO\MutationGate\Cli\Registry\Lookup;
use NightWorksIO\MutationGate\Cli\SystemClock;
use NightWorksIO\MutationGate\Core\Ci\BuildkiteStep;
use NightWorksIO\MutationGate\Core\Ci\CiEnvironment;
use NightWorksIO\MutationGate\Core\Ci\CiMarker;
use NightWorksIO\MutationGate\Core\Ci\Variables;
use NightWorksIO\MutationGate\Core\Config\BuiltinCiPlan;
use NightWorksIO\MutationGate\Core\Config\BuiltinRunner;
use NightWorksIO\MutationGate\Core\Config\Choice;
use NightWorksIO\MutationGate\Core\Config\Ci;
use NightWorksIO\MutationGate\Core\Config\Definition\Builtins;
use NightWorksIO\MutationGate\Core\Config\Invalid;
use NightWorksIO\MutationGate\Core\Config\Layer;
use NightWorksIO\MutationGate\Core\Config\Listed;
use NightWorksIO\MutationGate\Core\Config\Name;
use NightWorksIO\MutationGate\Core\Config\Options;
use NightWorksIO\MutationGate\Core\Config\Problem;
use NightWorksIO\MutationGate\Core\Config\ProjectRoot;
use NightWorksIO\MutationGate\Core\Config\Shards;
use NightWorksIO\MutationGate\Core\File\Workspace;
use NightWorksIO\MutationGate\Core\Format\Json;
use NightWorksIO\MutationGate\Core\Format\Member;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Registry\Origin;
use NightWorksIO\MutationGate\Core\Runner\Withheld;
use NightWorksIO\MutationGate\Core\ThisPackage;
use NightWorksIO\MutationGate\Core\Troubleshooting\Guide;
use NightWorksIO\MutationGate\Extension\Extensions;
use NightWorksIO\MutationGate\Port\ChangeSource;
use NightWorksIO\MutationGate\Port\Repository;
use NightWorksIO\MutationGate\Tests\Support\Configs;
use NightWorksIO\MutationGate\Tests\Support\Environment;
use NightWorksIO\MutationGate\Tests\Support\NativeCodeception;
use NightWorksIO\MutationGate\Tests\Support\NativePhpSpec;
use NightWorksIO\MutationGate\Tests\Support\NativePhpUnit;
use NightWorksIO\MutationGate\Tests\Support\NativeTesto;

$registry = static fn(): Extensions => new FirstParty()->extend(Extensions::of(Origin::of(ThisPackage::COMPOSER)));

it('is named in this package\'s own composer.json', function (): void {
    $manifest = json_decode((string) file_get_contents(sprintf('%s/composer.json', dirname(__DIR__, 3))), associative: true);

    expect($manifest)->toMatchArray(['name' => ThisPackage::COMPOSER])
        ->toHaveKey('extra.mutation-gate.extensions.0', FirstParty::class);
});

it('registers the Cloud Storage and Azure proof stores, each read-only in a job without its credentials', function () use (
    $registry,
): void {
    $stores = Builtins::stores(ProjectRoot::origin());
    $gcs = static fn(Extensions $registered): object => Lookup::in($registered)
        ->proofStore(Name::of('gcs'), Configs::builtin($stores, 'gcs', '{"bucket": "acme"}'));
    $azure = static fn(Extensions $registered): object => Lookup::in($registered)
        ->proofStore(Name::of('azure'), Configs::builtin($stores, 'azure', '{"account": "acme", "container": "ledgers"}'));
    $tokenless = ['GOOGLE_APPLICATION_CREDENTIALS' => null, 'MUTATION_GATE_GCS_TOKEN' => null, 'MUTATION_GATE_AZURE_TOKEN' => null, 'ACTIONS_ID_TOKEN_REQUEST_URL' => null];

    expect($gcs(Environment::during([...$tokenless, 'MUTATION_GATE_GCS_TOKEN' => 'ya29'], $registry)))->toBeInstanceOf(GcsBucket::class)
        ->and($gcs(Environment::during($tokenless, $registry)))->toBeInstanceOf(PublicLedger::class)
        ->and($azure(Environment::during([...$tokenless, 'MUTATION_GATE_AZURE_TOKEN' => 'eyJ'], $registry)))->toBeInstanceOf(ContainerLedger::class)
        ->and($azure(Environment::during($tokenless, $registry)))->toBeInstanceOf(PublicLedger::class);
});

it('registers the directory and the bucket proof stores, the bucket read-only in a job without its keys', function () use (
    $registry,
): void {
    $stores = Builtins::stores(ProjectRoot::origin());
    $bucket = static fn(Extensions $registered): object => Lookup::in($registered)
        ->proofStore(Name::of('s3'), Configs::builtin($stores, 's3', '{"bucket": "ledgers"}'));
    $keys = ['AWS_ACCESS_KEY_ID' => 'AKIA', 'AWS_SECRET_ACCESS_KEY' => 'secret'];
    $without = ['AWS_ACCESS_KEY_ID' => null, 'AWS_SECRET_ACCESS_KEY' => null];

    expect(Lookup::in($registry())->proofStore(Name::of('directory'), Configs::builtin($stores, 'directory')))
        ->toEqual(LedgerDirectory::at(Workspace::ledger()->value()))
        ->and($bucket(Environment::during($keys, $registry)))->toBeInstanceOf(BucketLedger::class)
        ->and($bucket(Environment::during($without, $registry)))->toBeInstanceOf(PublicLedger::class);
});

it('registers the cost model that learns from every shard', function () use ($registry): void {
    expect(Lookup::in($registry())->costModel(Name::of('learned'), Shards::none()->costs()->model()->options()))
        ->toBeInstanceOf(MeasuredCosts::class);
});

it('registers a CI plan for each CI it knows, and plain JSON', function () use ($registry): void {
    $plan = static fn(string $name): object => Lookup::in($registry())
        ->ciPlan(Name::of($name), Ci::none()->planOptions(Name::of($name)));

    expect($plan('github'))->toBeInstanceOf(GitHubPlan::class)
        ->and($plan('gitlab'))->toBeInstanceOf(GitLabPlan::class)
        ->and($plan('buildkite'))->toBeInstanceOf(BuildkitePlan::class)
        ->and($plan('circleci'))->toBeInstanceOf(CircleCiPlan::class)
        ->and($plan('azure'))->toBeInstanceOf(AzurePlan::class)
        ->and($plan('bitbucket'))->toBeInstanceOf(BitbucketPlan::class)
        ->and($plan('jenkins'))->toBeInstanceOf(JenkinsPlan::class)
        ->and($plan('json'))->toBeInstanceOf(JsonPlan::class);
});

it('registers git, and git with GitHub\'s word on its proofs, as change sources and repositories', function () use (
    $registry,
): void {
    $lookup = Lookup::in($registry());

    expect($lookup->changeSource(Name::of('git'), Options::none()))->toBeInstanceOf(Git::class)
        ->and($lookup->repository(Name::of('git'), Options::none()))->toBeInstanceOf(Git::class)
        ->and($lookup->changeSource(Name::of('github'), Options::none()))->toBeInstanceOf(ChangeSource::class)
        ->and($lookup->repository(Name::of('github'), Options::none()))->toBeInstanceOf(Repository::class);
});

it('verifies GitHub\'s word by the check-run its check option names, and takes git\'s alone without one', function (
    string $options,
    string $source,
) use ($registry): void {
    $run = ['GITHUB_REPOSITORY' => 'octo/gate', 'GITHUB_SHA' => 'head'];
    $lookup = Lookup::in($registry());
    $built = Environment::during(
        $run,
        static fn(): object => $lookup->changeSource(Name::of('github'), Configs::options($options)),
    );
    $repository = Environment::during(
        $run,
        static fn(): object => $lookup->repository(Name::of('github'), Configs::options($options)),
    );

    expect($built::class)->toBe($source)
        ->and($repository::class)->toBe($source);
})->with([
    'a check' => ['{"check": "mutation / verdict"}', PassedPullRequests::class],
    'no check' => ['{}', Git::class],
    'an empty check' => ['{"check": ""}', Git::class],
    'a check that is not text' => ['{"check": 3}', Git::class],
]);

it('registers a loader for every config format, the tree sources and the presets', function () use ($registry): void {
    $loader = static fn(string $name): object => Lookup::in($registry())->configLoader(Name::of($name), Options::none());

    expect($loader('php'))->toBeInstanceOf(PhpConfig::class)
        ->and($loader('json'))->toBeInstanceOf(JsonConfig::class)
        ->and($loader('yaml'))->toBeInstanceOf(YamlConfig::class)
        ->and($loader('neon'))->toBeInstanceOf(NeonConfig::class)
        ->and(Lookup::in($registry())->treeSource(Name::of('phpunit'), Options::none()))->toBeInstanceOf(PhpUnitTrees::class)
        ->and(Lookup::in($registry())->treeSource(Name::of('composer'), Options::none()))->toBeInstanceOf(AutoloadTrees::class)
        ->and(Lookup::in($registry())->preset(Name::of('laravel')))->toBeInstanceOf(Layer::class);
});

it('registers Infection as a runner, built from the options the flows write', function () use ($registry): void {
    expect(Lookup::in($registry())->runner(Name::of('infection'), Options::none()))->toBeInstanceOf(Infection::class)
        ->and(Lookup::in($registry())->runner(Name::of('infection'), Configs::options('{"timeout": "ten"}')))->toBeInstanceOf(Invalid::class);
});

it('registers Pest as a runner, in the vendor directory Composer installed the project into', function () use (
    $registry,
): void {
    expect(Lookup::in($registry())->runner(Name::of('pest'), Options::none()))
        ->toEqual(PestOptions::runner(
            Options::none(),
            ComposerVendor::of('.'),
            new CapDirectory(),
            new PackageDirectory(),
            new LocalProcesses(
                new SystemClock(),
                Saying::on(KeptLog::over(ServedProgress::orOn(ErrorOutputLog::onErrorOutput())), new SystemClock(), new SystemGauge(SystemGauge::MEMINFO, '.')),
            ),
            NotGiven::value(),
            PestPlugin::class,
            Outbreak::beneath(Options::none(), (string) getcwd(), Resources::at(Shipped::Outbreak)),
            ShippedExtension::beneath(Options::none(), Resources::at(Shipped::Outbreak), new PrintedDeclarations()),
            new PestPlacements(),
        ));
});

it('registers the PHPUnit runner, in the vendor directory Composer installed the project into, from the options the flows write', function () use (
    $registry,
): void {
    expect(Lookup::in($registry())->runner(Name::of('phpunit'), Options::none()))
        ->toEqual(NativeRunner::fromOptions(Options::none(), BuiltinRunner::PhpUnit, NativePhpUnit::framework(...), ComposerVendor::of('.'), new CapDirectory(), new LocalProcesses(new SystemClock(), Saying::on(KeptLog::over(ServedProgress::orOn(ErrorOutputLog::onErrorOutput())), new SystemClock(), new SystemGauge(SystemGauge::MEMINFO, '.')))))
        ->and(Lookup::in($registry())->runner(Name::of('phpunit'), Configs::options('{"timeout": "ten"}')))->toBeInstanceOf(Invalid::class);
});

it('registers the PhpSpec runner, in the vendor directory Composer installed the project into, from the options the flows write', function () use (
    $registry,
): void {
    expect(Lookup::in($registry())->runner(Name::of('phpspec'), Options::none()))
        ->toEqual(NativeRunner::fromOptions(Options::none(), BuiltinRunner::PhpSpec, NativePhpSpec::framework(...), ComposerVendor::of('.'), new CapDirectory(), new LocalProcesses(new SystemClock(), Saying::on(KeptLog::over(ServedProgress::orOn(ErrorOutputLog::onErrorOutput())), new SystemClock(), new SystemGauge(SystemGauge::MEMINFO, '.')))))
        ->and(Lookup::in($registry())->runner(Name::of('phpspec'), Configs::options('{"timeout": "ten"}')))->toBeInstanceOf(Invalid::class);
});

it('registers the Codeception runner, in the vendor directory Composer installed the project into, from the options the flows write', function () use (
    $registry,
): void {
    expect(Lookup::in($registry())->runner(Name::of('codeception'), Options::none()))
        ->toEqual(NativeRunner::fromOptions(Options::none(), BuiltinRunner::Codeception, NativeCodeception::framework(...), ComposerVendor::of('.'), new CapDirectory(), new LocalProcesses(new SystemClock(), Saying::on(KeptLog::over(ServedProgress::orOn(ErrorOutputLog::onErrorOutput())), new SystemClock(), new SystemGauge(SystemGauge::MEMINFO, '.')))))
        ->and(Lookup::in($registry())->runner(Name::of('codeception'), Configs::options('{"timeout": "ten"}')))->toBeInstanceOf(Invalid::class);
});

it('registers the Testo runner, in the vendor directory Composer installed the project into, from the options the flows write', function () use (
    $registry,
): void {
    expect(Lookup::in($registry())->runner(Name::of('testo'), Options::none()))
        ->toEqual(NativeRunner::fromOptions(Options::none(), BuiltinRunner::Testo, NativeTesto::framework(...), ComposerVendor::of('.'), new CapDirectory(), new LocalProcesses(new SystemClock(), Saying::on(KeptLog::over(ServedProgress::orOn(ErrorOutputLog::onErrorOutput())), new SystemClock(), new SystemGauge(SystemGauge::MEMINFO, '.')))))
        ->and(Lookup::in($registry())->runner(Name::of('testo'), Configs::options('{"timeout": "ten"}')))->toBeInstanceOf(Invalid::class);
});

it('registers the console, every file report, GitHub\'s three and the badge by name', function () use ($registry): void {
    $reporter = static fn(string $name, string $options = '{}'): object => Lookup::in($registry())->reporter(Name::of($name), Configs::options($options));
    $sarif = Environment::during(['CI' => 'true'], static fn(): object => $reporter('sarif', '{"path": "build/mutation.sarif"}'));

    expect($reporter('console'))->toBeInstanceOf(ConsoleReport::class)
        ->and($reporter('problems', '{"only": "changed"}'))->toBeInstanceOf(ProblemsReport::class)
        ->and($reporter('json', '{"path": "build/mutation.json"}'))->toEqual(JsonReportFile::at('build/mutation.json'))
        ->and($reporter('stryker', '{"path": "build/mutation-report.json"}'))->toEqual(StrykerReportFile::at('build/mutation-report.json', '.'))
        ->and($reporter('junit', '{"path": "build/junit.xml"}'))->toEqual(JUnitReportFile::at('build/junit.xml'))
        ->and($reporter('digest', '{"path": "build/digest.txt"}'))->toEqual(DigestReportFile::at('build/digest.txt'))
        ->and($sarif)->toEqual(SarifReportFile::at(
            'build/mutation.sarif',
            Guide::ofInstalled(InstalledVersions::getPrettyVersion(ThisPackage::COMPOSER) ?? ''),
        ))
        ->and($reporter('gitlab', '{"path": "build/gl-code-quality.json"}'))->toEqual(CodeQualityReportFile::at('build/gl-code-quality.json'))
        ->and($reporter('sonar', '{"path": "build/mutation-sonar.json"}'))->toEqual(SonarReportFile::at(
            'build/mutation-sonar.json',
            '.',
            Guide::ofInstalled(InstalledVersions::getPrettyVersion(ThisPackage::COMPOSER) ?? ''),
        ))
        ->and($reporter('sonar'))->toBeInstanceOf(Invalid::class)
        ->and($reporter('kill-matrix', '{"path": "build/kill-matrix.csv"}'))->toEqual(KillMatrixFile::at('build/kill-matrix.csv'))
        ->and($reporter('tests', '{"path": "build/tests.json"}'))->toEqual(TestsReportFile::at('build/tests.json'))
        ->and($reporter('html', '{"path": "build/html"}'))->toBeInstanceOf(HtmlReportDirectory::class)
        ->and($reporter('github-annotations'))->toEqual(Annotations::printingTo('php://stdout'))
        ->and($reporter('github-summary'))->toBeInstanceOf(StepSummary::class)
        ->and($reporter('github-comment'))->toBeInstanceOf(PullRequestComment::class)
        ->and($reporter('gitlab-comment'))->toBeInstanceOf(MergeRequestNote::class)
        ->and($reporter('bitbucket-comment'))->toBeInstanceOf(BitbucketComment::class)
        ->and($reporter('bitbucket-insights'))->toBeInstanceOf(CodeInsights::class)
        ->and($reporter('badge'))->toBeInstanceOf(BadgeDirectory::class)
        ->and($reporter('json'))->toBeInstanceOf(Invalid::class);
});

it('withholds both Buildkite agent tokens though the step it is given cannot build the plan', function () use (
    $registry,
): void {
    $buildkite = BuiltinCiPlan::Buildkite->named();
    $ci = Ci::of(
        plan: Choice::of($buildkite->value(), Options::none()),
        buildkiteStep: BuildkiteStep::of(Json::object(Member::of(BuildkiteStep::COMMAND, 7))),
    );
    $chosen = new Chosen($registry());

    expect($chosen->ciPlan(Choice::of($buildkite->value(), $ci->planOptions($buildkite))))->toBeInstanceOf(Invalid::class)
        ->and([...$chosen->withheld($ci, Withheld::nothing(), Listed::of())])
        ->toContain('BUILDKITE_AGENT_ACCESS_TOKEN', 'BUILDKITE_AGENT_TOKEN');
});

it('detects the plan of the CI a job runs in, GitHub Actions first, and none anywhere else', function (
    Variables $environment,
    Name|NotGiven $plan,
): void {
    $registry = new FirstParty()->extend(Extensions::of(Origin::of(ThisPackage::COMPOSER)));

    expect($registry->detectedCiPlan(CiEnvironment::of($environment)->shows(...)))->toEqual($plan);
})->with([
    'GitHub Actions' => [fn(): Variables => Variables::of(['GITHUB_ACTIONS' => 'true']), fn(): Name => BuiltinCiPlan::GitHub->named()],
    'GitLab CI' => [fn(): Variables => Variables::of(['GITLAB_CI' => 'true']), fn(): Name => BuiltinCiPlan::GitLab->named()],
    'Buildkite' => [fn(): Variables => Variables::of(['BUILDKITE' => 'true']), fn(): Name => BuiltinCiPlan::Buildkite->named()],
    'CircleCI' => [fn(): Variables => Variables::of(['CIRCLECI' => 'true']), fn(): Name => BuiltinCiPlan::CircleCi->named()],
    'Azure DevOps' => [fn(): Variables => Variables::of(['TF_BUILD' => 'True']), fn(): Name => BuiltinCiPlan::Azure->named()],
    'Bitbucket Pipelines' => [fn(): Variables => Variables::of(['CI' => 'true', 'BITBUCKET_BUILD_NUMBER' => '12']), fn(): Name => BuiltinCiPlan::Bitbucket->named()],
    'Jenkins' => [fn(): Variables => Variables::of(['CI' => 'true', 'BUILD_TAG' => 'jenkins-gate-main-4']), fn(): Name => BuiltinCiPlan::Jenkins->named()],
    'GitHub Actions before any other' => [
        fn(): Variables => Variables::of(['GITLAB_CI' => 'true', 'GITHUB_ACTIONS' => 'true']),
        fn(): Name => BuiltinCiPlan::GitHub->named(),
    ],
    'GitLab CI before Buildkite' => [
        fn(): Variables => Variables::of(['BUILDKITE' => 'true', 'GITLAB_CI' => 'true']),
        fn(): Name => BuiltinCiPlan::GitLab->named(),
    ],
    'Buildkite before CircleCI' => [
        fn(): Variables => Variables::of(['CIRCLECI' => 'true', 'BUILDKITE' => 'true']),
        fn(): Name => BuiltinCiPlan::Buildkite->named(),
    ],
    'CircleCI before Azure DevOps' => [
        fn(): Variables => Variables::of(['TF_BUILD' => 'True', 'CIRCLECI' => 'true']),
        fn(): Name => BuiltinCiPlan::CircleCi->named(),
    ],
    'Azure DevOps before Bitbucket Pipelines' => [
        fn(): Variables => Variables::of(['BITBUCKET_BUILD_NUMBER' => '12', 'TF_BUILD' => 'True']),
        fn(): Name => BuiltinCiPlan::Azure->named(),
    ],
    'Bitbucket Pipelines before Jenkins' => [
        fn(): Variables => Variables::of(['BUILD_TAG' => 'jenkins-gate-main-4', 'BITBUCKET_BUILD_NUMBER' => '12']),
        fn(): Name => BuiltinCiPlan::Bitbucket->named(),
    ],
    'a variable not set to true' => [fn(): Variables => Variables::of(['GITLAB_CI' => '1']), fn(): NotGiven => NotGiven::value()],
    'no CI' => [fn(): Variables => Variables::of([]), fn(): NotGiven => NotGiven::value()],
]);

it('keeps GitHub Actions for github where an extension claims it too, and detects the extension\'s own CI', function (): void {
    $extension = Extensions::of(Origin::of('acme/ci'))
        ->withCiPlan(
            Name::of('acme'),
            static fn(): Invalid => Invalid::because(Problem::at('x', 'unbuilt')),
            Withheld::nothing(),
            CiMarker::saying('GITHUB_ACTIONS'),
        )
        ->withCiPlan(
            Name::of('acme-own'),
            static fn(): Invalid => Invalid::because(Problem::at('x', 'unbuilt')),
            Withheld::nothing(),
            CiMarker::setting('ACME_BUILD'),
        );
    $registry = new FirstParty()->extend(Extensions::of(Origin::of(ThisPackage::COMPOSER)))->merge($extension);

    expect($registry instanceof Extensions ? $registry->detectedCiPlan(CiEnvironment::of(Variables::of(['GITHUB_ACTIONS' => 'true']))->shows(...)) : $registry)
        ->toEqual(BuiltinCiPlan::GitHub->named())
        ->and($registry instanceof Extensions ? $registry->detectedCiPlan(CiEnvironment::of(Variables::of(['ACME_BUILD' => '42']))->shows(...)) : $registry)
        ->toEqual(Name::of('acme-own'));
});

it('registers Mago, PHPStan and Psalm as static analysers, reading the config the gate hands them', function () use ($registry): void {
    expect(Lookup::in($registry())->staticChecker(Name::of('mago'), Options::none()))->toBeInstanceOf(Mago::class)
        ->and(Lookup::in($registry())->staticChecker(Name::of('phpstan'), Options::none()))->toBeInstanceOf(PhpStan::class)
        ->and(Lookup::in($registry())->staticChecker(Name::of('psalm'), Options::none()))->toBeInstanceOf(Psalm::class)
        ->and(Lookup::in($registry())->staticChecker(Name::of('phpstan'), Configs::options('{"config": 5}')))
        ->toBeInstanceOf(Invalid::class)
        ->and(Lookup::in($registry())->staticChecker(Name::of('psalm'), Configs::options('{"config": 5}')))
        ->toBeInstanceOf(Invalid::class);
});
