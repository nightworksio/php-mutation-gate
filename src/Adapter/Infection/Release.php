<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Infection;

use function array_map;
use function implode;

/**
 * The Infection releases whose places `infection:patch` rewrites were
 * checked against, each from its tag: every 0.35 release ships each as the
 * hunks expect. The runner contracts run the lowest and the highest.
 *
 * @internal
 */
enum Release: string
{
    case V0_35_0 = '0.35.0';
    case V0_35_1 = '0.35.1';
    case V0_35_2 = '0.35.2';
    case V0_35_3 = '0.35.3';
    case V0_35_4 = '0.35.4';
    case V0_35_5 = '0.35.5';
    case V0_35_6 = '0.35.6';
    case V0_35_7 = '0.35.7';
    case V0_35_8 = '0.35.8';
    case V0_35_9 = '0.35.9';
    case V0_35_10 = '0.35.10';
    case V0_35_11 = '0.35.11';
    case V0_35_12 = '0.35.12';
    case V0_35_13 = '0.35.13';
    case V0_35_14 = '0.35.14';
    case V0_35_15 = '0.35.15';
    case V0_35_16 = '0.35.16';

    /** Every release the patch supports, as a person reads the list. */
    public static function listed(): string
    {
        return implode(', ', array_map(static fn(self $release): string => $release->value, self::cases()));
    }
}
