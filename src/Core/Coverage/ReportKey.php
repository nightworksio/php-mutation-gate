<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Coverage;

/**
 * The keys of php-code-coverage's PHP report the gate reads.
 *
 * @internal
 */
enum ReportKey: string
{
    case BuildInformation = 'buildInformation';
    case Timestamp = 'timestamp';
    case Runtime = 'runtime';
    case Name = 'name';
    case Version = 'version';
    case VendorUrl = 'vendorUrl';
    case PhpCodeCoverage = 'phpCodeCoverage';
    case SerializationFormat = 'serializationFormat';
    case DriverInformation = 'driverInformation';
    case Granularity = 'granularity';
    case Git = 'git';
    case OriginUrl = 'originUrl';
    case Branch = 'branch';
    case Commit = 'commit';
    case Status = 'status';
    case IsClean = 'isClean';
    case BasePath = 'basePath';
    case CodeCoverage = 'codeCoverage';
    case TestResults = 'testResults';
    case Time = 'time';
}
