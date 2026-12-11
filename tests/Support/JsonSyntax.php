<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Tests\Support;

use function json_decode;
use function json_last_error_msg;
use function sprintf;

/** Why text is not JSON, in the words the decoder of the PHP the tests run on gives, as the gate quotes them. */
final class JsonSyntax
{
    /** The decoder's words for the text, ended with a full stop. */
    public static function why(string $text): string
    {
        json_decode($text);

        return sprintf('%s.', json_last_error_msg());
    }
}
