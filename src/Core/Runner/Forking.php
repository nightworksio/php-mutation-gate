<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Runner;

use Closure;

use function function_exists;

use Phar;

/**
 * Whether this PHP can fork a process and signal it: what a split stream
 * needs (ADR-0117).
 *
 * @internal
 */
final readonly class Forking
{
    public static function isAvailable(): bool
    {
        return self::where(function_exists(...));
    }

    /**
     * Whether a PHP whose functions this tells of can fork a process and signal it.
     *
     * @param Closure(string): bool $exists whether a function is there, by its name
     */
    public static function where(Closure $exists): bool
    {
        return $exists('pcntl_fork') && $exists('posix_kill');
    }

    /**
     * Whether this process can fork a child that goes on loading the gate's
     * classes beside it: not where the gate runs from its PHAR, whose open
     * archive a child shares with its parent, so that a class each loads at
     * once reads as corrupt (ADR-0224).
     */
    public static function besideTheGate(): bool
    {
        return self::beside(forks: self::isAvailable(), phar: Phar::running(returnPhar: false));
    }

    /** Whether a process that forks so, running from the PHAR of this name or from none, forks a child beside it. */
    public static function beside(bool $forks, string $phar): bool
    {
        return $forks && $phar === '';
    }
}
