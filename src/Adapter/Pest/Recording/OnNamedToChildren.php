<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Recording;

use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;

/**
 * Names a test of a coverage run to the processes it starts, as its preparation starts (see NamedToChildren).
 *
 * @internal
 */
final readonly class OnNamedToChildren implements PreparationStartedSubscriber
{
    public function __construct(private NamedToChildren $named)
    {
    }

    public function notify(PreparationStarted $event): void
    {
        $this->named->begun($event->test()->id());
    }
}
