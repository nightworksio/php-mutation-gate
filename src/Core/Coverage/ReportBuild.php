<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Coverage;

use function is_bool;
use function is_int;
use function is_string;

/**
 * A report's build information, held to what php-code-coverage's reader asks
 * of it in every serialization format the gate reads.
 *
 * @internal
 */
final readonly class ReportBuild
{
    public static function isValid(mixed $information): bool
    {
        $coverage = ReportMembers::of($information, ReportKey::PhpCodeCoverage);

        return is_string(ReportMembers::of($information, ReportKey::Timestamp))
            && ReportMembers::texts(
                ReportMembers::of($information, ReportKey::Runtime),
                ReportKey::Name,
                ReportKey::Version,
                ReportKey::VendorUrl,
            )
            && ReportMembers::texts($coverage, ReportKey::Version)
            && is_int(ReportMembers::of($coverage, ReportKey::SerializationFormat))
            && self::isDriver(ReportMembers::of($coverage, ReportKey::DriverInformation))
            && self::isGit($information);
    }

    /** The driver's name and version, and the granularity it measured at where it says one. */
    private static function isDriver(mixed $driver): bool
    {
        $granularity = ReportMembers::of($driver, ReportKey::Granularity);

        return ReportMembers::named($driver, ReportKey::Name, ReportKey::Version)
            && (! ReportMembers::holds($driver, ReportKey::Granularity)
                || (is_string($granularity) && Granularity::tryFrom($granularity) instanceof Granularity));
    }

    /** The commit the report was written at, where it says one. */
    private static function isGit(mixed $information): bool
    {
        $git = ReportMembers::of($information, ReportKey::Git);

        return ! ReportMembers::holds($information, ReportKey::Git)
            || (ReportMembers::texts(
                $git,
                ReportKey::OriginUrl,
                ReportKey::Branch,
                ReportKey::Commit,
                ReportKey::Status,
            )
                && is_bool(ReportMembers::of($git, ReportKey::IsClean)));
    }
}
