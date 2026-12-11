<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Coverage;

use function is_array;
use function is_float;
use function is_int;
use function is_string;

use NightWorksIO\MutationGate\Core\NotGiven;

/**
 * A report's results, as php-code-coverage writes them: each test's seconds,
 * by its id.
 *
 * @internal
 */
final readonly class ReportTimes
{
    /** @return array<string, float>|NotGiven each test's seconds, by its id; nothing where a result is otherwise */
    public static function of(mixed $results): array|NotGiven
    {
        $times = [];

        foreach (is_array($results) ? $results : [] as $test => $result) {
            $time = ReportMembers::of($result, ReportKey::Time);

            if (! is_string($test) || !is_float($time) && !is_int($time)) {
                return NotGiven::value();
            }

            $times[$test] = (float) $time;
        }

        return is_array($results) ? $times : NotGiven::value();
    }
}
