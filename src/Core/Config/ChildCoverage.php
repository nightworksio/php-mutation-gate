<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Config;

/**
 * `pest.childCoverage`: whether the lines the PHP processes a test starts run count, in a coverage run the gate
 * starts, as lines the test ran (ADR-0360).
 */
enum ChildCoverage: string
{
    /** A test's map holds only the lines its own process ran. */
    case Off = 'off';

    /** A test's map holds the lines each PHP process it started ran as well. */
    case Counted = 'counted';

    /** The builder's call that sets it. */
    public function php(): string
    {
        return match ($this) {
            self::Off => 'PestChildren::coverageOff()',
            self::Counted => 'PestChildren::coverageCounted()',
        };
    }
}
