<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Serve;

use Closure;
use NightWorksIO\MutationGate\Core\Runner\ProcessLog;
use NightWorksIO\MutationGate\Core\Serve\ServeFrame;
use NightWorksIO\MutationGate\Core\Serve\ServeStream;

use function sprintf;

/**
 * What a run says of its processes while it waits on them, said to the
 * client a daemon's child serves, on its error output (ADR-0078): the child's
 * own error output is the daemon's, which no client reads. Outside a served
 * child it is said on the log it stands over.
 *
 * @internal
 */
final class ServedProgress implements ProcessLog
{
    /** @var list<Connection> the client this process serves, where it serves one */
    private static array $clients = [];

    private function __construct(private readonly ProcessLog $log)
    {
    }

    /** Saying to the client this process serves, and on this log where it serves none. */
    public static function orOn(ProcessLog $log): self
    {
        return new self($log);
    }

    /**
     * What a run answers, this process serving this client while it runs, as
     * a daemon's child does for its request, and none once it has ended.
     *
     * @param Closure(): int $run
     */
    public static function whileServing(Connection $client, Closure $run): int
    {
        self::$clients = [$client];

        try {
            return $run();
        } finally {
            self::$clients = [];
        }
    }

    public function say(string $line): void
    {
        if (self::$clients === []) {
            $this->log->say($line);

            return;
        }

        self::$clients[0]->sent(ServeFrame::written(ServeStream::Error, sprintf("%s\n", $line))->line());
    }
}
