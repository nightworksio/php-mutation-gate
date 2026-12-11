<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Coverage;

/**
 * What a driver says it measured, in a report php-code-coverage writes in
 * serialization format 5 or later.
 *
 * @internal
 */
enum Granularity: string
{
    case Line = 'Line';
    case LineAndBranch = 'LineAndBranch';
    case LineBranchAndPath = 'LineBranchAndPath';
}
