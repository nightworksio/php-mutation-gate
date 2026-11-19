<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Cli\Flow;

use function array_diff_key;
use function array_filter;
use function array_flip;
use function array_intersect_key;
use function array_key_exists;
use function array_map;
use function array_values;
use function count;

use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Config\Settings;
use NightWorksIO\MutationGate\Core\Config\TimeoutMode;
use NightWorksIO\MutationGate\Core\Config\Toggle;
use NightWorksIO\MutationGate\Core\Control\AbnormalEnds;
use NightWorksIO\MutationGate\Core\Control\Control;
use NightWorksIO\MutationGate\Core\Control\ControlKind;
use NightWorksIO\MutationGate\Core\Control\ControlKinds;
use NightWorksIO\MutationGate\Core\Control\ControlRuns;
use NightWorksIO\MutationGate\Core\Control\Controls;
use NightWorksIO\MutationGate\Core\Control\CrashControls;
use NightWorksIO\MutationGate\Core\Control\HeavyMutants;
use NightWorksIO\MutationGate\Core\Control\KillControls;
use NightWorksIO\MutationGate\Core\Control\MemoryControls;
use NightWorksIO\MutationGate\Core\Control\TimeoutControls;
use NightWorksIO\MutationGate\Core\Control\UnnamedKillControls;
use NightWorksIO\MutationGate\Core\Cost\Step;
use NightWorksIO\MutationGate\Core\Coverage\CoverageMap;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\File\Paths;
use NightWorksIO\MutationGate\Core\Hold\HeldCovered;
use NightWorksIO\MutationGate\Core\Mutant\Evidences;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Runner\Forking;
use NightWorksIO\MutationGate\Core\Runner\LimitBounds;
use NightWorksIO\MutationGate\Core\Runner\MutationRequest;
use NightWorksIO\MutationGate\Core\Runner\Pool;
use NightWorksIO\MutationGate\Core\Runner\UnfilteredRuns;
use NightWorksIO\MutationGate\Core\Time\Seconds;

use function usort;

/**
 * The controls of one runner invocation (ADR-0008): each timeout, each kill a
 * test is named for, each kill no test is named for whose ending does not
 * vouch for it, and each mutant out of memory judged by its tests run
 * unmutated, those that fit in the time left side by side, the controls of
 * the request's first files first, and each heavy timeout by its parts
 * (see PartedRuns), the first round of them queued in the controls' pool
 * behind the controls, so the pool's places the controls leave idle run
 * them (ADR-0201), and the later rounds after them. A split stream's
 * verdicts need no control (ADR-0117).
 *
 * @internal
 */
final readonly class Controlling
{
    public function __construct(
        private Adapters $adapters,
        private Settings $settings,
        private TimeLeft $timeLeft,
        private Stopwatch $stopwatch,
        private CoverageMap $map,
        private HeldCovered $held,
        private PartedRuns $parted,
    ) {
    }

    /**
     * The mutants, each timeout, each kill a test is named for, each kill no
     * test is named for whose ending does not vouch for it, and each mutant
     * out of memory judged by its unmutated control (see TimeoutControls,
     * KillControls, UnnamedKillControls and MemoryControls), and each heavy
     * timeout by its parts, the first round of them run beside the controls
     * and the rest after them (see PartedRuns), with the
     * evidence of each unnamed kill its control vouches for, a control
     * two of them share run once: those that fit in the time left run side
     * by side, in the request's pool, and the rest are unjudged. Under
     * `timeouts.mode: unjudged` no timeout has a control; under
     * `controls.kills: false` no kill, under `controls.memory: false` no
     * mutant out of memory, and under `timeouts.parts: false` no mutant is
     * judged by its parts (ADR-0142).
     */
    public function controlled(
        Mutants $mutants,
        MutationRequest $request,
        Evidences $evidence,
        StepsOverlap $overlap,
    ): Controlled|CannotJudge {
        [$timeouts, $kills, $memory, $unnamed, $heavy, $asked, $kinds] = $this->judges($mutants, $request, $evidence);

        if ($asked === []) {
            $overlap->stop();

            return $this->partedIn(new Controlled($mutants, $evidence), $heavy, $request);
        }

        $first = $this->parted->firstRound($heavy, $request->pool()->processes());
        $kinds = $kinds->asking(ControlKind::HeavyPart, Controls::of(...$first));
        [$runs, $left] = $this->ranWith($asked, $request, $overlap, $kinds, $first);
        $fallback = $runs instanceof CannotJudge ? [] : [...$kills->fallback($runs, $left)];
        [$again, $leftAgain] = $fallback === []
            ? [ControlRuns::none(), Controls::none()]
            : $this->ranOf($fallback, $request, ControlKinds::otherwise(ControlKind::Kill));

        if ($runs instanceof CannotJudge || $again instanceof CannotJudge) {
            return $runs instanceof CannotJudge ? $runs : $again;
        }

        $controlled = new Controlled(
            $unnamed->applied(
                $memory->applied(
                    $kills->applied(
                        $timeouts->applied($mutants, $runs, $left),
                        $runs->and($again),
                        $left->and($leftAgain),
                    ),
                    $runs,
                    $left,
                ),
                $runs,
                $left,
            ),
            $unnamed->vouching($mutants, $evidence, $runs, $left),
        );

        return $this->partedIn($controlled, $heavy, $request, $runs);
    }

    /**
     * Whether a run under these settings controls its kills: where
     * `controls.kills` is on and its mutants are not judged in split
     * streams, whose verdicts need no control (ADR-0117).
     */
    public static function controlsKills(Settings $settings): bool
    {
        $splits = $settings->effective()->running()->pest()->splits($settings->runner()->choice());

        return $settings->toggles()->on(Toggle::ControlsKills) && (!$splits || !Forking::isAvailable());
    }

    /** The bounds of a kill's control in this pool: the mutant limits, up to `timeouts.controlMost`. */
    public static function killBounds(Settings $settings, Pool $pool): LimitBounds
    {
        $limits = $settings->triage()->limits();

        return $pool->bounding($limits->bounds())->upToInstead($limits->controlMost());
    }

    /**
     * The controls these mutants ask for, before their survivors are screened.
     *
     * @return list<Control>
     */
    public function asked(Mutants $mutants, MutationRequest $request, Evidences $evidence): array
    {
        return $this->judges($mutants, $request, $evidence)[5];
    }

    /**
     * The controls of these mutants, as each judge asks for them: each
     * timeout's, each named kill's, each mutant's out of memory and each
     * unnamed kill's, and the heavy timeouts judged by their parts instead.
     *
     * With what asked for each control, by its key.
     *
     * @return array{
     *     TimeoutControls,
     *     KillControls,
     *     AbnormalEnds,
     *     UnnamedKillControls,
     *     HeavyMutants,
     *     list<Control>,
     *     ControlKinds,
     * }
     */
    private function judges(Mutants $mutants, MutationRequest $request, Evidences $evidence): array
    {
        $run = $this->adapters->runner->behaviour()->selection();
        $unfiltered = $this->unfilteredIn($mutants, $evidence);
        $bounds = $request->pool()->bounding($this->settings->triage()->limits()->bounds());
        $controllable = $this->unstreamed($mutants, $evidence);
        $toggles = $this->settings->toggles();
        $timed = $this->settings->triage()->timeouts() === TimeoutMode::Unjudged ? Mutants::none() : $controllable;
        $heavy = $this->parted->among($toggles->on(Toggle::TimeoutsParts) ? $timed : Mutants::none(), $run, $bounds);
        $killed = $toggles->on(Toggle::ControlsKills) ? $controllable : Mutants::none();
        $outOfMemory = $toggles->on(Toggle::ControlsMemory) ? $controllable : Mutants::none();
        $timeouts = TimeoutControls::of(
            $heavy->without($timed),
            $unfiltered,
            $this->map,
            $this->held,
            $run,
            $bounds->perTest(),
        );
        $controls = self::killBounds($this->settings, $request->pool());
        $kills = KillControls::of(
            $killed,
            $evidence,
            $this->map,
            $this->held,
            $run,
            $controls,
            $this->settings->triage()->flaky()->killControls(),
            $this->settings->effective()->running()->pest()->longFilter(),
        );
        $memory = AbnormalEnds::of(
            MemoryControls::of($outOfMemory, $unfiltered, $this->map, $this->held, $run, $bounds),
            CrashControls::of($controllable, $unfiltered, $this->map, $this->held, $run, $bounds),
        );
        $unnamed = UnnamedKillControls::of($killed, $evidence, $this->map, $this->held, $run, $controls);
        $asked = [...Controls::of(...[
            ...$timeouts->asked(),
            ...$kills->asked(),
            ...$unnamed->asked(),
            ...$memory->asked(),
        ])];
        $kinds = ControlKinds::otherwise(ControlKind::Kills)
            ->asking(ControlKind::Timeout, $timeouts->asked())
            ->asking(ControlKind::Kills, $kills->asked())
            ->asking(ControlKind::UnnamedKill, $unnamed->asked());
        $kinds = $memory->asking($kinds);

        return [$timeouts, $kills, $memory, $unnamed, $heavy, $asked, $kinds];
    }

    /**
     * What these controls found: those started beside the survivors' runs
     * again taken, and the rest run now, as {@see ranOf()} runs them.
     *
     * @param  non-empty-list<Control>                  $asked
     * @param  list<Control>                            $beside the first round of the heavy mutants' parts
     * @return array{ControlRuns|CannotJudge, Controls}
     */
    private function ranWith(
        array $asked,
        MutationRequest $request,
        StepsOverlap $overlap,
        ControlKinds $kinds,
        array $beside,
    ): array {
        $started = $overlap->taken($this->stopwatch);

        if (! $started instanceof ControlRuns) {
            return $started instanceof CannotJudge
                ? [$started, Controls::none()]
                : $this->ranOf($asked, $request, $kinds, Step::Controls, $beside);
        }

        $rest = array_values(array_filter($asked, static fn(Control $control): bool => ! $started->holds($control)));

        if ($rest === []) {
            return [$started, Controls::none()];
        }

        [$runs, $left] = $this->ranOf($rest, $request, $kinds, Step::Controls, $beside);

        return [$runs instanceof CannotJudge ? $runs : $started->and($runs), $left];
    }

    /** The mutants no split stream judged: a stream's verdicts need no control (ADR-0117). */
    private function unstreamed(Mutants $mutants, Evidences $evidence): Mutants
    {
        $controllable = [];

        foreach ($mutants as $mutant) {
            if (! $evidence->of($mutant->id())->isStreamed()) {
                $controllable[] = $mutant;
            }
        }

        return Mutants::of(...$controllable);
    }

    /**
     * What the controls found, each heavy mutant judged by its parts, those
     * of its parts that ran beside the controls taken as found; or why a part
     * cannot be judged.
     */
    private function partedIn(
        Controlled $controlled,
        HeavyMutants $heavy,
        MutationRequest $request,
        ControlRuns|NotGiven $found = new NotGiven(),
    ): Controlled|CannotJudge {
        $mutants = $this->parted->judged(
            $controlled->mutants,
            $heavy,
            $request->pool()->processes(),
            fn(array $asked, array $ahead): array => $this->ranOf(
                $asked,
                $request,
                ControlKinds::otherwise(ControlKind::HeavyPart),
                Step::HeavyParts,
                $ahead,
            ),
            $found,
        );

        return $mutants instanceof CannotJudge ? $mutants : new Controlled($mutants, $controlled->evidence);
    }

    /** The test files each of these mutants' own runs loaded with no filter, as the evidence says. */
    private function unfilteredIn(Mutants $mutants, Evidences $evidence): UnfilteredRuns
    {
        $unfiltered = UnfilteredRuns::none();

        foreach ($mutants as $mutant) {
            $files = $evidence->of($mutant->id())->unfiltered();
            $unfiltered = $files instanceof NotGiven ? $unfiltered : $unfiltered->with($mutant->id(), $files);
        }

        return $unfiltered;
    }

    /**
     * What these controls found, those that fit in the time left run side by
     * side in the request's pool and timed as this step, the controls of the
     * request's first files first (ADR-0146), each allowed its own limit, and
     * those the time left had no room for: a control too long for it keeps
     * no shorter one after it from running. Where they all fit, those beside them that fit in the time
     * left run too, in the pool's spare room. The step records where each
     * control's time went, as what asked for it (ADR-0167).
     *
     * @param  non-empty-list<Control>                  $asked
     * @param  list<Control>                            $beside
     * @return array{ControlRuns|CannotJudge, Controls}
     */
    private function ranOf(
        array $asked,
        MutationRequest $request,
        ControlKinds $kinds,
        Step $step = Step::Controls,
        array $beside = [],
    ): array {
        $asked = $this->inOrderOf($asked, $request->files());
        $limits = array_map(static fn(Control $control): Seconds => $control->limit(), $asked);
        $places = array_flip($this->timeLeft->fittingEach($limits, $request->pool()->processes()));
        $fitting = array_intersect_key($asked, $places);
        $room = count($fitting) === count($asked) ? array_filter(
            $beside,
            fn(Control $control): bool => $this->timeLeft->fits($control->limit()),
        ) : [];
        $from = $this->stopwatch->now();
        $ran = Controls::of(...$fitting, ...$room);
        $runs = $fitting === []
            ? ControlRuns::none()
            : $this->adapters->runner->controls($this->parted->placed($this->timeLeft->retimed($request), $ran), $ran);
        $times = $runs instanceof ControlRuns ? $kinds->timesOf($ran, $runs) : [];

        $this->stopwatch->handled($step, $from, count($ran), ...$times);

        return [$runs, Controls::of(...array_diff_key($asked, $places))];
    }

    /**
     * These controls, those of the first of these files first, in the order
     * they came otherwise: a batch's files in the order its units were taken.
     *
     * @param  list<Control> $asked
     * @return list<Control>
     */
    private function inOrderOf(array $asked, Paths $files): array
    {
        $places = array_flip(array_map(static fn(Path $file): string => $file->value(), [...$files]));
        $after = count($places);
        $placeOf = static function (Control $control) use ($places, $after): int {
            $file = $control->file()->value();

            return array_key_exists($file, $places) ? $places[$file] : $after;
        };
        usort($asked, static fn(Control $one, Control $other): int => $placeOf($one) <=> $placeOf($other));

        return $asked;
    }
}
