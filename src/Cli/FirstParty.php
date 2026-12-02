<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Cli;

use function class_exists;

use Closure;

use function getcwd;
use function getenv;
use function is_int;
use function is_string;

use NightWorksIO\MutationGate\Adapter\Alert\AlertReporter;
use NightWorksIO\MutationGate\Adapter\Alert\Channel;
use NightWorksIO\MutationGate\Adapter\Azure\AzurePlan;
use NightWorksIO\MutationGate\Adapter\Azure\BuildSummary;
use NightWorksIO\MutationGate\Adapter\Azure\ContainerLedger;
use NightWorksIO\MutationGate\Adapter\Azure\PullRequestComment as AzureComment;
use NightWorksIO\MutationGate\Adapter\Bitbucket\BitbucketPlan;
use NightWorksIO\MutationGate\Adapter\Bitbucket\CodeInsights;
use NightWorksIO\MutationGate\Adapter\Bitbucket\PullRequestComment as BitbucketComment;
use NightWorksIO\MutationGate\Adapter\Buildkite\BuildAnnotation;
use NightWorksIO\MutationGate\Adapter\Buildkite\BuildkitePlan;
use NightWorksIO\MutationGate\Adapter\CircleCi\CircleCiPlan;
use NightWorksIO\MutationGate\Adapter\Codeception\CodeceptionFramework;
use NightWorksIO\MutationGate\Adapter\Codeception\Installation as CodeceptionInstallation;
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
use NightWorksIO\MutationGate\Adapter\Http\HttpExchange;
use NightWorksIO\MutationGate\Adapter\Infection\Infection;
use NightWorksIO\MutationGate\Adapter\Jenkins\JenkinsPlan;
use NightWorksIO\MutationGate\Adapter\Json\JsonPlan;
use NightWorksIO\MutationGate\Adapter\Mago\Mago;
use NightWorksIO\MutationGate\Adapter\Native\NativeRunner;
use NightWorksIO\MutationGate\Adapter\Native\PestPlacements;
use NightWorksIO\MutationGate\Adapter\Opcache\PrintedDeclarations;
use NightWorksIO\MutationGate\Adapter\Otlp\OtlpReporter;
use NightWorksIO\MutationGate\Adapter\Outbreak\Outbreak;
use NightWorksIO\MutationGate\Adapter\Outbreak\ShippedExtension;
use NightWorksIO\MutationGate\Adapter\Pest\Pest;
use NightWorksIO\MutationGate\Adapter\Pest\PestOptions;
use NightWorksIO\MutationGate\Adapter\PhpSpec\Installation as PhpSpecInstallation;
use NightWorksIO\MutationGate\Adapter\PhpSpec\PhpSpecFramework;
use NightWorksIO\MutationGate\Adapter\PhpStan\PhpStan;
use NightWorksIO\MutationGate\Adapter\PhpUnit\Installation;
use NightWorksIO\MutationGate\Adapter\PhpUnit\PhpUnitFramework;
use NightWorksIO\MutationGate\Adapter\Process\ErrorOutputLog;
use NightWorksIO\MutationGate\Adapter\Process\KeptLog;
use NightWorksIO\MutationGate\Adapter\Process\LocalProcesses;
use NightWorksIO\MutationGate\Adapter\Process\Saying;
use NightWorksIO\MutationGate\Adapter\Psalm\Psalm;
use NightWorksIO\MutationGate\Adapter\Runtime\CapDirectory;
use NightWorksIO\MutationGate\Adapter\Runtime\SystemGauge;
use NightWorksIO\MutationGate\Adapter\S3\BucketLedger;
use NightWorksIO\MutationGate\Adapter\Serve\ServedProgress;
use NightWorksIO\MutationGate\Adapter\Testo\Installation as TestoInstallation;
use NightWorksIO\MutationGate\Adapter\Testo\TestoFramework;
use NightWorksIO\MutationGate\Cli\Config\KeyedStore;
use NightWorksIO\MutationGate\Cli\Config\PublicBucket;
use NightWorksIO\MutationGate\Cli\Config\Registered;
use NightWorksIO\MutationGate\Core\Change\ProvingRange;
use NightWorksIO\MutationGate\Core\Ci\Variables;
use NightWorksIO\MutationGate\Core\Config\BuiltinAnalyser;
use NightWorksIO\MutationGate\Core\Config\BuiltinCiPlan;
use NightWorksIO\MutationGate\Core\Config\BuiltinCostModel;
use NightWorksIO\MutationGate\Core\Config\BuiltinReporter;
use NightWorksIO\MutationGate\Core\Config\BuiltinRunner;
use NightWorksIO\MutationGate\Core\Config\BuiltinStore;
use NightWorksIO\MutationGate\Core\Config\BuiltinVersionControl;
use NightWorksIO\MutationGate\Core\Config\Invalid;
use NightWorksIO\MutationGate\Core\Config\Key;
use NightWorksIO\MutationGate\Core\Config\Listed;
use NightWorksIO\MutationGate\Core\Config\Options;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Native\TestLayout;
use NightWorksIO\MutationGate\Core\OwnArchive;
use NightWorksIO\MutationGate\Core\Runner\Withheld;
use NightWorksIO\MutationGate\Core\Troubleshooting\Guide;
use NightWorksIO\MutationGate\Extension\Extension;
use NightWorksIO\MutationGate\Extension\Extensions;
use NightWorksIO\MutationGate\Port\ChangeSource;
use NightWorksIO\MutationGate\Port\ProofStore;
use NightWorksIO\MutationGate\Port\Reporter;
use NightWorksIO\MutationGate\Port\Repository;
use Symfony\Component\HttpClient\HttpClient;

/**
 * This package's own adapters and presets, registered through the same
 * discovery as any other package's, and named in this package's
 * `composer.json`.
 *
 * @internal
 */
final readonly class FirstParty implements Extension
{
    /** Where the gate runs: the project's root, which holds its repository. */
    private const string HERE = '.';

    public function extend(Extensions $extensions): Extensions
    {
        $environment = Variables::of(getenv());
        $clock = new SystemClock();
        $gauge = new SystemGauge(SystemGauge::MEMINFO, self::HERE);
        $saying = Saying::on(
            KeptLog::over(ServedProgress::orOn(ErrorOutputLog::onErrorOutput())),
            $clock,
            $gauge,
        );
        $processes = new LocalProcesses($clock, $saying);
        $public = new PublicBucket(HttpClient::create());
        $s3 = $this->keyed(BuiltinStore::S3, BucketLedger::fromOptions(...), $public->s3(...), $environment);
        $gcs = $this->keyed(
            BuiltinStore::Gcs,
            static fn(Options $options): ProofStore|Invalid => GcsBucket::configured(
                $options,
                $environment,
                HttpExchange::over(HttpClient::create()),
            ),
            $public->gcs(...),
            $environment,
        );
        $azure = $this->keyed(
            BuiltinStore::Azure,
            static fn(Options $options): ProofStore|Invalid => ContainerLedger::configured(
                $options,
                $environment,
                HttpExchange::over(HttpClient::create()),
            ),
            $public->azure(...),
            $environment,
        );

        return Registered::config($extensions, class_exists(...))
            ->withProofStore(BuiltinStore::Directory->named(), LedgerDirectory::fromOptions(...))
            ->withProofStore(BuiltinStore::S3->named(), $s3)
            ->withProofStore(BuiltinStore::Gcs->named(), $gcs)
            ->withProofStore(BuiltinStore::Azure->named(), $azure)
            ->withCostModel(BuiltinCostModel::Learned->named(), MeasuredCosts::fromOptions(...))
            ->withCiPlan(
                BuiltinCiPlan::GitHub->named(),
                GitHubPlan::fromOptions(...),
                GitHubPlan::withheld(),
                GitHubPlan::marker(),
            )
            ->withCiPlan(
                BuiltinCiPlan::GitLab->named(),
                GitLabPlan::fromOptions(...),
                GitLabPlan::withheld(),
                GitLabPlan::marker(),
            )
            ->withCiPlan(
                BuiltinCiPlan::Buildkite->named(),
                BuildkitePlan::fromOptions(...),
                BuildkitePlan::withheld(),
                BuildkitePlan::marker(),
            )
            ->withCiPlan(
                BuiltinCiPlan::CircleCi->named(),
                CircleCiPlan::fromOptions(...),
                CircleCiPlan::withheld(),
                CircleCiPlan::marker(),
            )
            ->withCiPlan(
                BuiltinCiPlan::Azure->named(),
                AzurePlan::fromOptions(...),
                AzurePlan::withheld(),
                AzurePlan::marker(),
            )
            ->withCiPlan(
                BuiltinCiPlan::Bitbucket->named(),
                BitbucketPlan::fromOptions(...),
                BitbucketPlan::withheld(),
                BitbucketPlan::marker(),
            )
            ->withCiPlan(
                BuiltinCiPlan::Jenkins->named(),
                JenkinsPlan::fromOptions(...),
                JenkinsPlan::withheld(),
                JenkinsPlan::marker(),
            )
            ->withCiPlan(
                BuiltinCiPlan::Json->named(),
                JsonPlan::fromOptions(...),
                JsonPlan::withheld(),
                JsonPlan::marker(),
            )
            ->withRunner(
                BuiltinRunner::Pest->named(),
                static fn(Options $options): Pest|Invalid => PestOptions::runner(
                    $options,
                    ComposerVendor::of(self::HERE),
                    new CapDirectory(),
                    new PackageDirectory(),
                    $processes,
                    OwnArchive::running(),
                    PestPlugin::class,
                    Outbreak::beneath($options, self::root(), Resources::at(Shipped::Outbreak)),
                    ShippedExtension::beneath($options, Resources::at(Shipped::Outbreak), new PrintedDeclarations()),
                    new PestPlacements(),
                ),
            )
            ->withReporter(BuiltinReporter::Console->named(), ConsoleReport::fromOptions(...))
            ->withReporter(BuiltinReporter::Json->named(), JsonReportFile::fromOptions(...))
            ->withReporter(BuiltinReporter::Stryker->named(), StrykerReportFile::fromOptions(...))
            ->withReporter(BuiltinReporter::JUnit->named(), JUnitReportFile::fromOptions(...))
            ->withReporter(
                BuiltinReporter::Sarif->named(),
                static fn(Options $options): Reporter|Invalid => SarifReportFile::configured(
                    $options,
                    self::guide(),
                ),
            )
            ->withReporter(BuiltinReporter::Html->named(), HtmlReportDirectory::fromOptions(...))
            ->withReporter(BuiltinReporter::Digest->named(), DigestReportFile::fromOptions(...))
            ->withReporter(BuiltinReporter::GitHubAnnotations->named(), Annotations::fromOptions(...))
            ->withReporter(
                BuiltinReporter::GitHubSummary->named(),
                static fn(Options $options): Reporter => StepSummary::configured($options, new SystemClock()),
            )
            ->withReporter(BuiltinReporter::GitHubComment->named(), PullRequestComment::fromOptions(...))
            ->withReporter(
                BuiltinReporter::GitLabComment->named(),
                static fn(Options $options): Reporter => MergeRequestNote::configured(
                    $options,
                    $environment,
                    HttpExchange::over(HttpClient::create()),
                ),
            )
            ->withReporter(
                BuiltinReporter::BitbucketComment->named(),
                static fn(Options $options): Reporter => BitbucketComment::configured(
                    $options,
                    $environment,
                    HttpExchange::over(HttpClient::create()),
                ),
            )
            ->withReporter(
                BuiltinReporter::BitbucketInsights->named(),
                static fn(): Reporter => CodeInsights::inEnvironment(
                    $environment,
                    HttpExchange::over(HttpClient::create(CodeInsights::CLIENT)),
                ),
            )
            ->withReporter(
                BuiltinReporter::AzureComment->named(),
                static fn(Options $options): Reporter => AzureComment::configured(
                    $options,
                    $environment,
                    HttpExchange::over(HttpClient::create()),
                ),
            )
            ->withReporter(
                BuiltinReporter::AzureSummary->named(),
                static fn(Options $options): Reporter => BuildSummary::configured($options, $environment, $clock),
            )
            ->withReporter(
                BuiltinReporter::BuildkiteAnnotation->named(),
                static fn(Options $options): Reporter => BuildAnnotation::configured(
                    $options,
                    $environment,
                    $processes,
                    self::HERE,
                ),
            )
            ->withReporter(
                BuiltinReporter::Badge->named(),
                static fn(Options $options): Reporter|Invalid => BadgeDirectory::configured(
                    $options,
                    new SystemClock(),
                ),
            )
            ->withReporter(BuiltinReporter::GitLab->named(), CodeQualityReportFile::fromOptions(...))
            ->withReporter(
                BuiltinReporter::Sonar->named(),
                static fn(Options $options): Reporter|Invalid => SonarReportFile::configured(
                    $options,
                    self::guide(),
                ),
            )
            ->withReporter(BuiltinReporter::KillMatrix->named(), KillMatrixFile::fromOptions(...))
            ->withReporter(BuiltinReporter::Tests->named(), TestsReportFile::fromOptions(...))
            ->withReporter(BuiltinReporter::Problems->named(), ProblemsReport::fromOptions(...))
            ->withReporter(BuiltinReporter::Slack->named(), $this->alerting(Channel::Slack))
            ->withReporter(BuiltinReporter::Discord->named(), $this->alerting(Channel::Discord))
            ->withReporter(BuiltinReporter::Webhook->named(), $this->alerting(Channel::Webhook))
            ->withReporter(
                BuiltinReporter::Otlp->named(),
                static fn(Options $options): Reporter|Invalid => OtlpReporter::configured($options, new SystemClock()),
            )
            ->withChangeSource(
                BuiltinVersionControl::Git->named(),
                static fn(Options $options): ChangeSource => self::git($options),
            )
            ->withRepository(
                BuiltinVersionControl::Git->named(),
                static fn(Options $options): Repository => self::git($options),
            )
            ->withChangeSource(
                BuiltinVersionControl::GitHub->named(),
                static fn(Options $options): ChangeSource => self::github($options),
            )
            ->withRepository(
                BuiltinVersionControl::GitHub->named(),
                static fn(Options $options): Repository => self::github($options),
            )
            ->withRunner(
                BuiltinRunner::Infection->named(),
                static fn(Options $options): Infection|Invalid => Infection::fromOptions(
                    $options,
                    new CapDirectory(),
                    new PackageDirectory(),
                    $processes,
                    OwnArchive::running(),
                ),
            )
            ->withRunner(
                BuiltinRunner::PhpUnit->named(),
                static fn(Options $options): NativeRunner|Invalid => NativeRunner::fromOptions(
                    $options,
                    BuiltinRunner::PhpUnit,
                    static fn(string $root, Path $vendor, TestLayout $tests): PhpUnitFramework => new PhpUnitFramework(
                        Installation::at($root, $vendor),
                        $tests,
                    ),
                    ComposerVendor::of(self::HERE),
                    new CapDirectory(),
                    $processes,
                ),
            )
            ->withRunner(
                BuiltinRunner::PhpSpec->named(),
                static fn(Options $options): NativeRunner|Invalid => NativeRunner::fromOptions(
                    $options,
                    BuiltinRunner::PhpSpec,
                    static fn(string $root, Path $vendor, TestLayout $tests): PhpSpecFramework => new PhpSpecFramework(
                        PhpSpecInstallation::at($root, $vendor),
                        $tests,
                    ),
                    ComposerVendor::of(self::HERE),
                    new CapDirectory(),
                    $processes,
                ),
            )
            ->withRunner(
                BuiltinRunner::Codeception->named(),
                static fn(Options $options): NativeRunner|Invalid => NativeRunner::fromOptions(
                    $options,
                    BuiltinRunner::Codeception,
                    static fn(string $root, Path $vendor, TestLayout $tests): CodeceptionFramework
                        => new CodeceptionFramework(CodeceptionInstallation::at($root, $vendor), $tests),
                    ComposerVendor::of(self::HERE),
                    new CapDirectory(),
                    $processes,
                ),
            )
            ->withRunner(
                BuiltinRunner::Testo->named(),
                static fn(Options $options): NativeRunner|Invalid => NativeRunner::fromOptions(
                    $options,
                    BuiltinRunner::Testo,
                    static fn(string $root, Path $vendor, TestLayout $tests): TestoFramework
                        => new TestoFramework(TestoInstallation::at($root, $vendor), $tests),
                    ComposerVendor::of(self::HERE),
                    new CapDirectory(),
                    $processes,
                ),
            )
            ->withStaticChecker(
                BuiltinAnalyser::Mago->named(),
                static fn(Options $options): Mago|Invalid => Mago::fromOptions(
                    $options,
                    self::root(),
                    ComposerVendor::on(self::root()),
                    $processes,
                ),
            )
            ->withStaticChecker(
                BuiltinAnalyser::PhpStan->named(),
                static fn(Options $options): PhpStan|Invalid => PhpStan::fromOptions(
                    $options,
                    self::root(),
                    $processes,
                ),
            )
            ->withStaticChecker(
                BuiltinAnalyser::Psalm->named(),
                static fn(Options $options): Psalm|Invalid => Psalm::fromOptions($options, self::root()),
            );
    }

    /**
     * An object store, read-only through its public URL in a job without the credentials this environment
     * would hold.
     *
     * @param  Closure(Options): (ProofStore|Invalid) $keyed   the store, built from its options
     * @param  Closure(Options): (ProofStore|Invalid) $keyless the store read-only, built from the same options
     * @return Closure(Options): (ProofStore|Invalid)
     */
    private function keyed(BuiltinStore $store, Closure $keyed, Closure $keyless, Variables $environment): Closure
    {
        return KeyedStore::of($store->credentials(), $keyed, $keyless, $environment)->build(...);
    }

    /** The project's root, where the gate runs, as an absolute path, which the analysers name files by. */
    /** The troubleshooting guide of the gate that runs, which its reports link into. */
    private static function guide(): Guide
    {
        return Guide::ofInstalled(InstalledGate::version()->version());
    }

    private static function root(): string
    {
        $here = getcwd();

        return is_string($here) ? $here : self::HERE;
    }

    /**
     * The reporter that sends alerts to this channel, reading the system's clock.
     *
     * @return Closure(Options): (Reporter|Invalid)
     */
    private function alerting(Channel $channel): Closure
    {
        return static fn(Options $options): Reporter|Invalid => AlertReporter::configured(
            $channel,
            $options,
            new SystemClock(),
        );
    }

    /**
     * Git, with GitHub's word on what the default branch already proved, by
     * the verdict's check-run its `check` option names; git's alone where it
     * names none.
     */
    private static function github(Options $options): ChangeSource&Repository
    {
        $check = $options->text(Key::of('check'));
        $range = $options->integer(Key::of('provingRange'));

        return PassedPullRequests::over(
            self::git($options),
            HttpClient::create(),
            getenv(),
            is_string($check) ? $check : '',
            is_int($range) ? $range : ProvingRange::STANDARD,
        );
    }

    /**
     * Git in the project, withholding what every run withholds and the names
     * and globs its `withhold` option lists, so git's own children never see
     * a credential the project's code may not.
     */
    private static function git(Options $options): Git
    {
        $withhold = $options->texts(Key::of('withhold'));

        return Git::withholding(
            self::HERE,
            $withhold instanceof Listed ? Withheld::standard()->and(Withheld::of(...$withhold)) : Withheld::standard(),
        );
    }
}
