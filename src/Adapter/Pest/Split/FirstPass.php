<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Split;

use function array_diff_key;
use function array_filter;

use NightWorksIO\MutationGate\Core\NotGiven;

/**
 * What a first pass of split streams found, and the sites it left for the
 * second: under `splitStream.killerStreams`, where any site has a likely
 * killer and PHPUnit selects tests by their ids, a pass that runs only those
 * killers, leaving every site without one to the second (ADR-0136);
 * otherwise a pass of the files of the shard's part that cover them, leaving
 * none.
 *
 * @internal
 */
final readonly class FirstPass
{
    /** The pass a first pass's streams are numbered by. */
    private const int PASS = 1;

    /**
     * @param array<string, array{string, int, string, array<string, string>}> $sites each mutant's file key, switch id,
     *                                                                                 likely killer and variables
     * @param array<string, list<string>>                                       $held  the covering tests a first pass
     *                                                                                 streams for each mutant
     */
    public function __construct(private array $sites, private array $held)
    {
    }

    /**
     * @return array{StreamVerdicts, array<string, array{string, int, string, array<string, string>}>}
     */
    public function of(Streaming $streaming, bool $killers): array
    {
        $hinted = array_filter($this->sites, static fn(array $site): bool => $site[2] !== '');
        $killed = $killers && $hinted !== []
            ? $streaming->killersPass(self::PASS, $hinted, StreamVerdicts::none())
            : NotGiven::value();

        return $killed instanceof StreamVerdicts
            ? [$killed, array_diff_key($this->sites, $hinted)]
            : [$streaming->pass(self::PASS, $this->sites, $this->held, StreamVerdicts::none()), []];
    }
}
