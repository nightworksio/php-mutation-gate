<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Recording;

use function getenv;
use function is_string;

use NightWorksIO\MutationGate\Adapter\Pest\ChildRecording;
use NightWorksIO\MutationGate\Adapter\Pest\GateVariable;
use PHPUnit\Event\EventFacadeIsSealedException;
use PHPUnit\Event\Facade;
use PHPUnit\Event\UnknownSubscriberTypeException;

use function putenv;
use function sprintf;

/**
 * Each test of a coverage run, named while it runs, from its preparation to
 * its end, to every PHP process it starts, where the run counts the lines of
 * those processes as the test's (ADR-0360): the process records its lines
 * as that test's (see ChildRecording). A process the run starts before or
 * between its tests is named none.
 *
 * @internal
 */
final readonly class NamedToChildren
{
    /** Naming where the adapter counts the lines of a test's processes and PHPUnit still takes subscribers. */
    public static function fromEnvironment(): self|Off
    {
        return self::listening(getenv(GateVariable::ChildLines->value), Facade::instance());
    }

    public static function listening(string|false $lines, Facade $events): self|Off
    {
        if (! is_string($lines) || $lines === '') {
            return Off::NamingToChildren;
        }

        $named = new self();

        try {
            $events->registerSubscribers(new OnNamedToChildren($named), new OnUnnamedToChildren($named));
        } catch (EventFacadeIsSealedException|UnknownSubscriberTypeException) {
            return Off::NamingToChildren;
        }

        return $named;
    }

    /** A test is being prepared: the processes it starts from now on record their lines as its. */
    public function begun(string $test): void
    {
        putenv(sprintf('%s=%s', ChildRecording::TEST, $test));
    }

    /** A test finished: a process started now records nothing. */
    public function ended(): void
    {
        putenv(ChildRecording::TEST);
    }
}
