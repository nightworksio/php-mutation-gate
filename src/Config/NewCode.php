<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Config;

use NightWorksIO\MutationGate\Core\Format\Json;

/** `newCode`: what a pull request's verdict holds beside its new code (ADR-0337). */
final readonly class NewCode implements Setting
{
    private function __construct(private Json $json)
    {
    }

    /**
     * `newCode.alone` true: a pull request, a merge group and `pre-push` are held to their new code alone and
     * run the units that hold it and none beside them, each tree shown against its floor without failing the run.
     */
    public static function heldAlone(): self
    {
        return new self(Json::at('newCode.alone', value: true));
    }

    /** `newCode.alone` false, as by default: a pull request is held to its trees and its new code. */
    public static function heldWithTheTrees(): self
    {
        return new self(Json::at('newCode.alone', value: false));
    }

    public function written(): Json
    {
        return $this->json;
    }
}
