<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Cli\Flow;

use function array_key_exists;

use Closure;

/**
 * What was made for each key, made once: a second ask of a key is answered
 * with what the first made.
 *
 * @template T of object
 *
 * @internal
 */
final class Once
{
    /** @var array<string, T> */
    private array $made = [];

    /**
     * @param  Closure(): T $making
     * @return T
     */
    public function of(string $key, Closure $making): object
    {
        if (! array_key_exists($key, $this->made)) {
            $this->made[$key] = $making();
        }

        return $this->made[$key];
    }
}
