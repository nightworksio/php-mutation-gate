<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Cli\Flow;

use NightWorksIO\MutationGate\Core\Change\CannotTell;
use NightWorksIO\MutationGate\Core\Change\Changes;
use NightWorksIO\MutationGate\Core\Config\Settings;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Proof\NewestProofs;
use NightWorksIO\MutationGate\Core\Sample\Candidate;
use NightWorksIO\MutationGate\Core\Sample\Sample;
use NightWorksIO\MutationGate\Core\Sample\Unsampled;
use NightWorksIO\MutationGate\Core\Unit\Units;

/**
 * The sample of a run held to its new code alone (ADR-0337): no unit drawn,
 * and every unit it would run that holds no line of new code left out, each
 * with the mutants it is estimated to hold, none where nothing says.
 *
 * @internal
 */
final readonly class NewCodeOnly
{
    public static function drawn(
        Adapters $adapters,
        Settings $settings,
        Inventory $inventory,
        Units $toRun,
        Changes $newCode,
        NewestProofs $newest,
        ChangeBase|CannotTell $base,
    ): Sample {
        $sampling = $settings->reach()->sampling();
        $estimated = UnitMutants::of($adapters, $settings, $newest);
        $unsampled = Unsampled::none();

        foreach ($toRun->except(Sampled::holdingNewCode($inventory, $newCode)) as $unit) {
            $candidate = $estimated->candidate($unit);
            $unsampled = $unsampled->with(
                $candidate instanceof Candidate ? $candidate : Candidate::of($unit, 0, NotGiven::value()),
            );
        }

        return Sample::drawn(
            SampleSeed::of($adapters, $sampling, $inventory->standing->head(), $base),
            $sampling->confidence(),
            $sampling->margin(),
        )->holding(Units::none(), $unsampled);
    }
}
