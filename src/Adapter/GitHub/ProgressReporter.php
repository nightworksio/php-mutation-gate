<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\GitHub;

use Closure;

use function getenv;
use function is_file;
use function is_string;

use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Ci\Variables;
use NightWorksIO\MutationGate\Core\File\Digest;
use NightWorksIO\MutationGate\Core\Http\Exchange;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Plan\ShardId;
use NightWorksIO\MutationGate\Core\Runner\Forking;
use NightWorksIO\MutationGate\Core\Runner\Gauge;
use NightWorksIO\MutationGate\Core\Runner\Polling;
use NightWorksIO\MutationGate\Core\Runner\ProcessLog;
use NightWorksIO\MutationGate\Core\Runner\RunningProcesses;
use NightWorksIO\MutationGate\Core\Runner\Signal;
use NightWorksIO\MutationGate\Core\Runner\SparedProcesses;
use NightWorksIO\MutationGate\Core\Time\Seconds;

use function pcntl_async_signals;
use function pcntl_fork;
use function pcntl_signal;
use function pcntl_waitpid;
use function posix_getpid;
use function posix_getppid;

use Psr\Clock\ClockInterface;

use function putenv;

use const SIGKILL;
use const SIGTERM;

use function sprintf;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;
use function usleep;

use const WNOHANG;

/**
 * A CI shard's progress, left as an artifact of the run every
 * `shards.progress` from the moment the shard starts, by a process of its
 * own forked from the gate's, which reaches the artifact service the gate
 * was handed over an exchange of its own and outlives the gate by a second
 * at most. Stopped with the
 * shard, it deletes the artifact it left, which only a lost job keeps
 * (ADR-0157).
 *
 * @internal
 */
final readonly class ProgressReporter
{
    /** How long the gate waits, once the shard ends, for its reporter to delete its artifact. */
    private const float GRACE = 10.0;

    private const string KEPT = 'mutation-gate-said-';

    /**
     * @param array{int, RunningProcesses}|NotGiven $reporter the reporter's process, and the processes it is
     *                                                  stopped among
     */
    private function __construct(private array|NotGiven $reporter, private string $said, private Seconds $grace)
    {
    }

    /** No progress: a shard outside CI, without a service, or with `shards.progress: 0s`. */
    public static function none(): self
    {
        return new self(NotGiven::value(), '', Seconds::of(self::GRACE));
    }

    /**
     * The progress of this shard, left through the service the gate was handed, every so long.
     *
     * @param Closure(int): never $ending how the reporter ends itself, by a signal
     */
    public static function started(
        Seconds $every,
        ArtifactAccess|CannotJudge|NotGiven $service,
        Variables $environment,
        Digest $plan,
        ShardId $shard,
        ClockInterface $clock,
        Gauge $gauge,
        Exchange $exchange,
        Closure $ending,
        RunningProcesses $processes,
    ): self {
        return self::startedWith(
            $every,
            $service,
            $environment,
            $plan,
            $shard,
            $clock,
            $gauge,
            $exchange,
            $ending,
            $processes,
            Seconds::of(self::GRACE),
        );
    }

    /**
     * @param Closure(int): never $ending how the reporter ends itself, by a signal
     * @param Seconds             $grace  how long the gate waits for its reporter once the shard ends
     */
    public static function startedWith(
        Seconds $every,
        ArtifactAccess|CannotJudge|NotGiven $service,
        Variables $environment,
        Digest $plan,
        ShardId $shard,
        ClockInterface $clock,
        Gauge $gauge,
        Exchange $exchange,
        Closure $ending,
        RunningProcesses $processes,
        Seconds $grace,
    ): self {
        $reached = $service instanceof ArtifactAccess ? RunArtifacts::of($service, $exchange) : $service;
        $said = $reached instanceof RunArtifacts && $every->seconds() > 0 && Forking::besideTheGate()
            ? tempnam(sys_get_temp_dir(), self::KEPT)
            : false;

        if (! $reached instanceof RunArtifacts || ! is_string($said)) {
            return self::none();
        }

        putenv(sprintf('%s=%s', ProcessLog::KEPT, $said));
        $gate = posix_getpid();
        $reporter = pcntl_fork();

        if ($reporter === 0) {
            try {
                self::report(
                    $every,
                    $reached->forked(),
                    $clock,
                    $gate,
                    static fn(RunArtifacts $artifacts): ProgressArtifacts => ProgressArtifacts::of(
                        $artifacts,
                        $plan,
                        RunArtifacts::attempt($environment),
                        $shard,
                    ),
                    ProgressReport::of($shard->number(), $gauge, $said),
                    $processes,
                );
            } finally {
                $ending(SIGKILL);
            }
        }

        return $reporter > 0
            ? new self([$reporter, $processes], $said, $grace)
            : new self(NotGiven::value(), $said, $grace)->stopped();
    }

    /** The reporter stopped, which deletes its artifact, killed where it takes too long, and the kept lines let go. */
    public function stop(): void
    {
        $this->stopped();
    }

    /**
     * The reporter's loop: a report left at once and then every so long,
     * until the gate is gone or stops it; stopped, it deletes what it left.
     * The process it runs in is the reporter the gate forked, whose parent
     * is the gate.
     *
     * @param Closure(RunArtifacts): ProgressArtifacts $artifacts
     */
    public static function report(
        Seconds $every,
        RunArtifacts $reached,
        ClockInterface $clock,
        int $gate,
        Closure $artifacts,
        ProgressReport $report,
        RunningProcesses $processes,
    ): void {
        $stopped = false;
        pcntl_async_signals(enable: true);
        pcntl_signal(SIGTERM, static function () use (&$stopped): void {
            $stopped = true;
        });
        $left = $artifacts($reached);
        $times = ReportTimes::startedAt((float) $clock->now()->format('U.u'), $every);

        while (! $stopped && posix_getppid() === $gate) {
            $now = (float) $clock->now()->format('U.u');

            if ($times->isDue($now)) {
                $left->leave($report->at($times->since($now), $processes->listed()));
                $times = $times->reported();
            }

            usleep($times->nap()->microseconds());
        }

        if ($stopped) {
            $left->clear();
        }
    }

    private function stopped(): self
    {
        if ($this->reporter instanceof NotGiven) {
            return $this->letGo();
        }

        [$reporter, $processes] = $this->reporter;
        $spared = SparedProcesses::toldOr($this->told(), $processes);
        $spared->signal($reporter, Signal::Terminate);
        $ended = static fn(): bool => pcntl_waitpid($reporter, $status, WNOHANG) !== 0;
        Polling::wait($this->grace, $ended, usleep(...));

        if (! $ended() && $spared->signal($reporter, Signal::Kill)) {
            pcntl_waitpid($reporter, $status);
        }

        return $this->letGo();
    }

    private function letGo(): self
    {
        putenv(ProcessLog::KEPT);

        if (is_file($this->said)) {
            unlink($this->said);
        }

        return $this;
    }

    /** What the gate's own process was told it spares; nothing where it was told none. */
    private function told(): string
    {
        return sprintf('%s', getenv(SparedProcesses::VARIABLE));
    }
}
