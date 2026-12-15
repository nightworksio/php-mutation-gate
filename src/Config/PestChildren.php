<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Config;

use NightWorksIO\MutationGate\Core\Config\ChildCoverage;
use NightWorksIO\MutationGate\Core\Config\ChildProcesses;
use NightWorksIO\MutationGate\Core\Format\Json;

/**
 * What reaches the PHP processes a Pest run's tests start, and what they
 * report back: whether a mutant is served to them (ADR-0150) and whether the
 * lines they run are their test's (ADR-0360): keys of `pest`.
 */
final readonly class PestChildren implements Setting
{
    private function __construct(private Json $json)
    {
    }

    /** `pest.childProcesses`, `serve`: every PHP process a mutant's test starts runs the mutant, as by default. */
    public static function processesServed(): self
    {
        return new self(Json::at('pest.childProcesses', ChildProcesses::Serve->value));
    }

    /** `pest.childProcesses`, `off`: a process a test starts runs the file as it is on disk (ADR-0150). */
    public static function processesOff(): self
    {
        return new self(Json::at('pest.childProcesses', ChildProcesses::Off->value));
    }

    /** `pest.childCoverage`, `counted`: the lines a test's PHP processes run are the test's too (ADR-0360). */
    public static function coverageCounted(): self
    {
        return new self(Json::at('pest.childCoverage', ChildCoverage::Counted->value));
    }

    /** `pest.childCoverage`, `off`: a test's map holds only the lines its own process ran, as by default. */
    public static function coverageOff(): self
    {
        return new self(Json::at('pest.childCoverage', ChildCoverage::Off->value));
    }

    public function written(): Json
    {
        return $this->json;
    }
}
