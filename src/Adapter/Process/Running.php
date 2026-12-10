<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Process;

use function clearstatcache;

use Closure;

use function fclose;
use function feof;
use function filesize;
use function getenv;
use function is_dir;
use function is_file;
use function is_int;
use function is_resource;
use function is_string;
use function min;

use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Runner\ChildProcess;
use NightWorksIO\MutationGate\Core\Runner\Environment;
use NightWorksIO\MutationGate\Core\Runner\Overrun;
use NightWorksIO\MutationGate\Core\Runner\Polling;
use NightWorksIO\MutationGate\Core\Runner\ProcessCommand;
use NightWorksIO\MutationGate\Core\Runner\Progress;
use NightWorksIO\MutationGate\Core\Runner\Ran;
use NightWorksIO\MutationGate\Core\Runner\SilenceLimit;
use NightWorksIO\MutationGate\Core\Runner\WorkerSlot;
use NightWorksIO\MutationGate\Core\Time\Seconds;

use function proc_close;
use function proc_get_status;
use function proc_open;
use function proc_terminate;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function stream_get_contents;
use function stream_select;
use function stream_set_blocking;
use function strval;
use function usleep;

/**
 * A process started in one place, until its command's deadline, or until it
 * has made no progress for its silence limit where it has one, or, where its
 * command is held to a grace, until that long past the time its pool starts
 * no more commands, if that comes first (ADR-0197), on a clock read in
 * seconds. What it prints is read as it prints it, so a wait on
 * running processes ends as soon as one prints or ends. It leads a session
 * of its own and runs in a cgroup of its own where the gate holds its
 * processes so (ADR-0158), and whatever it left is killed once it ends.
 *
 * @internal
 */
final class Running
{
    /**
     * The pipe the process reads from, closed as it starts, and the pipes it
     * writes its output and its errors to. No file is opened for it: a stream
     * wrapper a test or a mutation run put over files yields a stream PHP
     * cannot hand a process.
     */
    private const array DESCRIPTORS = [
        self::INPUT => ['pipe', 'r'],
        self::OUTPUT => ['pipe', 'w'],
        self::ERRORS => ['pipe', 'w'],
    ];

    private const int INPUT = 0;

    private const int OUTPUT = 1;

    private const int ERRORS = 2;

    /** The signal that ends a process at once, sent to one its tree's stop missed. */
    private const int KILL = 9;

    /** Why a command is not started: its directory is not there. */

    /** Why a command is not started: the system made no process for it. */
    private const string NOT_STARTED = 'No process could be started for %s.';

    /**
     * @param resource                   $process
     * @param array<int, resource>       $pipes   each pipe still open, by descriptor
     */
    private function __construct(
        private readonly mixed $process,
        private readonly int $place,
        private readonly float $started,
        private readonly float $until,
        private readonly bool $halts,
        private readonly SilenceLimit|NotGiven $silence,
        private Progress|NotGiven $progress,
        private array $pipes,
        private readonly TestEventsFile|NotGiven $tests,
        private readonly Holding $holding,
        private string $printedOut = '',
        private string $printedErrors = '',
    ) {
    }

    /**
     * A command started in a place, by its position among the places, at a
     * time, its pool starting no more commands from a time on; or how it
     * ended, where it could not be started.
     */
    public static function start(
        ProcessCommand $command,
        int $place,
        WorkerSlot $slot,
        float $now,
        float $startBy,
    ): self|Ran {
        $arguments = [...$command->arguments()];

        if (! is_dir($command->directory())) {
            return self::unstarted(sprintf(ChildProcess::NO_DIRECTORY, $command->directory()));
        }

        $holding = Holding::told();
        $pipes = [];
        set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            $process = proc_open(
                $holding->command($arguments),
                Unshared::over(self::DESCRIPTORS),
                $pipes,
                $command->directory(),
                self::environment($command->in($slot)->environment()),
            );
        } finally {
            restore_error_handler();
        }

        if (! is_resource($process)) {
            $holding->unstarted();

            return self::unstarted(sprintf(self::NOT_STARTED, $arguments[0]));
        }

        $pipes = Unshared::kept($pipes, self::DESCRIPTORS);
        fclose($pipes[self::INPUT]);
        unset($pipes[self::INPUT]);

        foreach ($pipes as $pipe) {
            stream_set_blocking($pipe, enable: false);
        }

        $silence = $command->silence();
        $bounds = Bounds::of($command, $now, $startBy);

        return new self(
            $process,
            $place,
            $now,
            $bounds->until(),
            $bounds->halts(),
            $silence,
            Progress::of($silence),
            $pipes,
            TestEventsFile::of($silence),
            $holding,
        );
    }

    /**
     * Waits until one of these processes prints or ends, or this long has
     * passed; a moment only where one has closed its pipes and runs on, as a
     * process does on its way out.
     */
    public static function awaitAny(Seconds $atMost, self ...$running): void
    {
        $read = [];
        $closing = false;

        foreach ($running as $process) {
            $read = [...$read, ...$process->pipes];
            $closing = $closing || $process->pipes === [];
        }

        $wait = $closing ? Seconds::of(min(Polling::moment()->seconds(), $atMost->seconds())) : $atMost;

        if ($read === []) {
            usleep($wait->microseconds());

            return;
        }

        $none = null;
        set_error_handler(static fn(): bool => true, E_WARNING);

        try {
            stream_select($read, $none, $none, 0, $wait->microseconds());
        } finally {
            restore_error_handler();
        }
    }

    /** The position of the place it runs in, free again once it ends. */
    public function place(): int
    {
        return $this->place;
    }

    /**
     * How it ended by a time: exited, or stopped with every process it started
     * where it runs past its deadline, has stalled or a test of it has run
     * past its own limit, or halted where it ran past its grace; nothing where
     * it runs on.
     */
    public function endedBy(float $now): Ran|NotGiven
    {
        $status = proc_get_status($this->process);

        return match (true) {
            ! $status['running'] => $this->exited(
                signalled: $status['signaled'],
                signal: $status['termsig'],
                code: $status['exitcode'],
                now: $now,
                pid: $status['pid'],
            ),
            $now >= $this->until => $this->stopped(
                $this->halts ? Ran::halted(...) : Ran::stopped(...),
                $now,
                $status['pid'],
            ),
            $this->hasStalled($now) => $this->stopped(Ran::silenced(...), $now, $status['pid']),
            default => $this->overranBy($now, $status['pid']),
        };
    }

    /**
     * How it ended by a time where it has ended, else stopped then with every
     * process it started.
     */
    public function stop(float $now): Ran
    {
        $end = $this->endedBy($now);

        return $end instanceof Ran
            ? $end
            : $this->stopped(Ran::stopped(...), $now, proc_get_status($this->process)['pid']);
    }

    /**
     * The environment it runs in: this process's own, with what `$_ENV`
     * holds over it, as Symfony's Process hands on, then what its command
     * tells and without what it unsets.
     *
     * @return array<string, string>
     */
    private static function environment(Environment $told): array
    {
        $variables = [];

        foreach (getenv() as $name => $value) {
            $variables[strval($name)] = $value;
        }

        foreach ($_ENV as $name => $value) {
            if (is_string($value)) {
                $variables[strval($name)] = $value;
            }
        }

        foreach ($told as $name => $value) {
            unset($variables[$name]);

            if (is_string($value)) {
                $variables[$name] = $value;
            }
        }

        return $variables;
    }

    private static function unstarted(string $why): Ran
    {
        return Ran::finished(succeeded: false, output: $why)->took(Seconds::of(0.0));
    }

    /** Whether, at this time, it has made no progress for its silence limit; never where it has none. */
    private function hasStalled(float $now): bool
    {
        if (! $this->silence instanceof SilenceLimit || ! $this->progress instanceof Progress) {
            return false;
        }

        $file = $this->silence->progress();
        clearstatcache();
        $size = is_file($file) ? filesize($file) : null;
        $this->progress = is_int($size) ? $this->progress->read($size, $now) : $this->progress;

        return $this->progress->hasStalled($now);
    }

    /** Stopped where the test it runs has run past its own limit; nothing, as it runs on, where it has not. */
    private function overranBy(float $now, int $pid): Ran|NotGiven
    {
        $overrun = $this->tests instanceof TestEventsFile ? $this->tests->overrun($now) : $this->tests;

        return $overrun instanceof Overrun
            ? $this->stopped(
                static fn(string $output, string $printed): Ran => Ran::overran($overrun, $output, $printed),
                $now,
                $pid,
            )
            : $this->runningOn();
    }

    /** Nothing, as it runs on, once what it printed so far is kept, so it never waits on a full pipe. */
    private function runningOn(): NotGiven
    {
        $this->read();

        return NotGiven::value();
    }

    /** Whatever each pipe holds now, kept; a pipe at its end is let go, which closes it. */
    private function read(): void
    {
        foreach ($this->pipes as $descriptor => $pipe) {
            $this->keep($descriptor, stream_get_contents($pipe));

            if (feof($pipe)) {
                unset($this->pipes[$descriptor]);
            }
        }
    }

    /** What a pipe printed, kept with what came through it before; nothing where it could not be read. */
    private function keep(int $descriptor, string|false $read): void
    {
        if ($descriptor === self::OUTPUT) {
            $this->printedOut .= $read;

            return;
        }

        $this->printedErrors .= $read;
    }

    /** How it ended where it exited: by a signal, or with a code. */
    private function exited(bool $signalled, int $signal, int $code, float $now, int $pid): Ran
    {
        $this->close();
        $memory = $this->holding->outOfMemory();
        $this->holding->ended($pid);
        $ran = $signalled
            ? Ran::signalled($signal, $this->output(), $this->printedOut, $memory)
            : Ran::exited($code, $this->output(), $this->printedOut, $memory);

        return $ran->took($this->since($now));
    }

    /** @param Closure(string, string): Ran $ended how it ended, by what it printed on both streams and on its output */
    private function stopped(Closure $ended, float $now, int $pid): Ran
    {
        $this->holding->stopped($pid);
        proc_terminate($this->process, self::KILL);
        $this->close();

        return $ended($this->output(), $this->printedOut)->took($this->since($now));
    }

    /** What is left in its pipes kept, the pipes let go, which closes them, and the process reaped. */
    private function close(): void
    {
        $this->read();
        $this->pipes = [];
        proc_close($this->process);
    }

    private function since(float $now): Seconds
    {
        return Seconds::of($now - $this->started);
    }

    private function output(): string
    {
        return sprintf('%s%s', $this->printedOut, $this->printedErrors);
    }
}
