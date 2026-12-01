<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Control\Controllable;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Mutant\Evidence;
use NightWorksIO\MutationGate\Core\Mutant\Evidences;
use NightWorksIO\MutationGate\Core\Mutant\Location;
use NightWorksIO\MutationGate\Core\Mutant\Mutant;
use NightWorksIO\MutationGate\Core\Mutant\MutantId;
use NightWorksIO\MutationGate\Core\Mutant\Mutants;
use NightWorksIO\MutationGate\Core\Mutant\MutantStatus;
use NightWorksIO\MutationGate\Core\Mutant\Mutation;
use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\Reason;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Time\Seconds;

/** A mutant of line 3 of src/Money.php that came out so, by its native id. */
function controllableMutant(string $nativeId, MutantStatus $status): Mutant
{
    return Mutant::of(
        MutantId::hash(Path::of('src/Money.php'), 'LessThan', sprintf("-<\n+%s", $nativeId), 0),
        $nativeId,
        Location::of(Path::of('src/Money.php'), Line::of(3), Line::of(3)),
        Mutation::of('LessThan', MutatorFamily::Boundary, sprintf("@@ @@\n-<\n+%s", $nativeId)),
        $status,
        Seconds::of(1.0),
    );
}

it('holds the mutants no stream judged, and of those a stream judged only a timeout that names the test it stopped at', function (): void {
    $at = Reason::overranStreamed(TestId::of('MoneyTest::adds'));
    $own = controllableMutant('own', MutantStatus::Killed);
    $named = controllableMutant('named', MutantStatus::TimedOut)->because($at);
    $nameless = controllableMutant('nameless', MutantStatus::TimedOut);
    $silent = controllableMutant('silent', MutantStatus::TimedOut)->because(Reason::silent(Seconds::of(2.0)));
    $killed = controllableMutant('killed', MutantStatus::Killed)->because($at);
    $streamed = Evidences::none();

    foreach ([$named, $nameless, $silent, $killed] as $mutant) {
        $streamed = $streamed->with($mutant->id(), Evidence::none()->streamed());
    }

    expect(Controllable::among(Mutants::of($own, $named, $nameless, $silent, $killed), $streamed))->toEqual(Mutants::of($own, $named))
        ->and(Controllable::among(Mutants::of($nameless, $silent, $killed), Evidences::none()))->toEqual(Mutants::of($nameless, $silent, $killed))
        ->and(Controllable::among(Mutants::none(), $streamed))->toEqual(Mutants::none());
});
