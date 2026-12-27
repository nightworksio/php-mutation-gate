<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Recording;

use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\FinishedSubscriber;

/**
 * Names no test to the processes a coverage run starts once its test finished (see NamedToChildren).
 *
 * @internal
 */
final readonly class OnUnnamedToChildren implements FinishedSubscriber
{
    public function __construct(private NamedToChildren $named)
    {
    }

    public function notify(Finished $event): void
    {
        $this->named->ended();
    }
}
