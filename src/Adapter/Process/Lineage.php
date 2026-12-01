<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Process;

use function getenv;
use function is_string;

use NightWorksIO\MutationGate\Core\Runner\SparedProcesses;

use function putenv;
use function sprintf;

/**
 * The processes the gate's own process spares (ADR-0310), listed once and
 * told to it, so each process it starts is let go without a listing of its
 * own; any other process, such as a test's, lists them each time.
 *
 * @internal
 */
final readonly class Lineage
{
    /** What this process spares, told to it: as it was told already, where it was; else as it lists them now. */
    public static function told(): SparedProcesses
    {
        $spared = self::spared();
        putenv(sprintf('%s=%s', SparedProcesses::VARIABLE, $spared->told()));

        return $spared;
    }

    /** What this process spares: as it was told, where it was told so itself; else as it lists them now. */
    public static function spared(): SparedProcesses
    {
        $told = getenv(SparedProcesses::VARIABLE);

        return SparedProcesses::toldOr(is_string($told) ? $told : '', new LiveProcesses());
    }
}
