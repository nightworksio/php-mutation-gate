<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Coverage;

use function array_all;
use function array_key_exists;
use function is_array;
use function is_string;

/**
 * The members of a value php-code-coverage's report holds, read without
 * trusting its shape: a member of anything that is not an array holding it
 * is none.
 *
 * @internal
 */
final readonly class ReportMembers
{
    /** A member of a value, or null where the value is no array holding it. */
    public static function of(mixed $value, ReportKey $key): mixed
    {
        return self::holds($value, $key) && is_array($value) ? $value[$key->value] : null;
    }

    public static function holds(mixed $value, ReportKey $key): bool
    {
        return is_array($value) && array_key_exists($key->value, $value);
    }

    /** Whether each of these members of a value is text. */
    public static function texts(mixed $value, ReportKey ...$keys): bool
    {
        return array_all($keys, fn(ReportKey $key): bool => is_string(self::of($value, $key)));
    }

    /** Whether each of these members of a value is text with something in it. */
    public static function named(mixed $value, ReportKey ...$keys): bool
    {
        return array_all($keys, fn(ReportKey $key): bool => self::texts($value, $key) && self::of($value, $key) !== '');
    }
}
