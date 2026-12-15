<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Recording;

/**
 * The plugin records nothing, guards nothing, names no killer, names no test,
 * orders no mutant's tests, stops no replay, times no test or names no test to its
 * processes: the adapter did not start this Pest for that,
 * or this is, or is not, a mutant's own process.
 *
 * @internal
 */
enum Off
{
    case Recording;
    case Guarding;
    case NamingKillers;
    case NamingTests;
    case Ordering;
    case Stopping;
    case TimingTests;
    case WatchingPackages;
    case NamingToChildren;
}
