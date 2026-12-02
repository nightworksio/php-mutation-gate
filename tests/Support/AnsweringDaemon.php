<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Tests\Support;

use function dirname;
use function file;
use function file_exists;
use function file_put_contents;
use function is_array;
use function is_string;

use NightWorksIO\MutationGate\Adapter\Pest\Split\OwnEnd;
use NightWorksIO\MutationGate\Adapter\Pest\Split\Stream;
use NightWorksIO\MutationGate\Adapter\Serve\Connection;
use NightWorksIO\MutationGate\Adapter\Serve\Listener;
use NightWorksIO\MutationGate\Core\NotGiven;

use function pcntl_fork;
use function pcntl_waitpid;
use function posix_getppid;

use RuntimeException;

use const SIGKILL;

use function sprintf;
use function touch;
use function unlink;

/**
 * A daemon on a Unix socket, forked from the test's process, that answers
 * each connection's one request line with the next of its lines, in turn,
 * closes a connection unanswered where its line is empty, and ends once it
 * gave every answer or none was asked for within a while.
 */
final readonly class AnsweringDaemon
{
    /** How many microseconds it waits for each connection before it ends, where nothing stops it sooner. */
    private const int WAITS = 30_000_000;

    /** How many microseconds pass between its looks for the file that stops it. */
    private const int LOOKS = 50_000;

    /** The file beside the socket that stops its wait once it is there. */
    private const string STOPPED = '%s.stopped';

    /** The file beside the socket each request line it read is written to. */
    private const string ASKED = '%s.asked';

    private function __construct(private int $process, private string $socket)
    {
    }

    /** One listening on this socket, its directory made the user's alone, answering so. */
    public static function on(string $socket, string ...$answers): self
    {
        return self::after(0, $socket, ...$answers);
    }

    /**
     * One that answers each request this many microseconds after it read it. No fork of a split stream judges the
     * test from here, as a child would share the daemon (ADR-0176).
     */
    public static function after(int $microseconds, string $socket, string ...$answers): self
    {
        Stream::unforkable();
        $listener = Listener::directoryMade(dirname($socket)) ? Listener::boundTo($socket) : null;

        if (! $listener instanceof Listener) {
            throw new RuntimeException(sprintf('No daemon can listen on %s.', $socket));
        }

        $process = pcntl_fork();

        if ($process === 0) {
            self::answered($listener, $microseconds, $socket, ...$answers);
            OwnEnd::by(SIGKILL);
        }

        $listener->closed();

        return new self($process, $socket);
    }

    /** The daemon ended and its socket removed. */
    public function stopped(): void
    {
        $this->ended();

        foreach ([$this->socket, sprintf(self::ASKED, $this->socket), sprintf(self::STOPPED, $this->socket)] as $left) {
            if (file_exists($left)) {
                unlink($left);
            }
        }
    }

    /**
     * Each request line it read, once it answered every one or stopped waiting.
     *
     * @return list<string>
     */
    public function asked(): array
    {
        $this->ended();
        $asked = file(sprintf(self::ASKED, $this->socket), FILE_IGNORE_NEW_LINES);

        return is_array($asked) ? $asked : [];
    }

    /** Each connection the listener takes answered with the next of these lines. */
    private static function answered(Listener $listener, int $microseconds, string $socket, string ...$answers): void
    {
        $test = posix_getppid();

        foreach ($answers as $answer) {
            $connection = self::awaited($listener, sprintf(self::STOPPED, $socket), $test) ? $listener->accepted() : [];

            if ($connection === []) {
                return;
            }

            self::answeredOn($connection[0], $listener, $microseconds, sprintf(self::ASKED, $socket), $answer);
        }
    }

    /**
     * Whether a connection waits on the listener, before the file that stops the wait is there, the wait is over,
     * or the test's process, by this id, is gone: a daemon whose test was ended outlives it by one look.
     */
    private static function awaited(Listener $listener, string $stopped, int $test): bool
    {
        for ($waited = 0; $waited < self::WAITS && ! file_exists($stopped) && posix_getppid() === $test; $waited += self::LOOKS) {
            [$waiting] = Listener::ready($listener, [], self::LOOKS);

            if ($waiting) {
                return true;
            }
        }

        return false;
    }

    /** The daemon's wait stopped, and the daemon ended. */
    private function ended(): void
    {
        touch(sprintf(self::STOPPED, $this->socket));
        pcntl_waitpid($this->process, $status);
    }

    /**
     * One request read, written to the file of those asked, and answered so
     * once the listener took no other connection for this many microseconds.
     */
    private static function answeredOn(Connection $connection, Listener $listener, int $microseconds, string $asked, string $answer): void
    {
        $read = $connection->line();
        file_put_contents($asked, is_string($read) ? $read : "\n", FILE_APPEND);
        Listener::ready($microseconds > 0 ? $listener : NotGiven::value(), [], $microseconds);
        $connection->sent($answer === '' ? '' : sprintf("%s\n", $answer));
        $connection->closed();
    }
}
