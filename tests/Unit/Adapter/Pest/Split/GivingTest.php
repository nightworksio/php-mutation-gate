<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\GateVariable;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\KillerFile;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\RecordLine;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\StreamCounts;
use NightWorksIO\MutationGate\Adapter\Pest\Split\Giving;
use NightWorksIO\MutationGate\Adapter\Pest\Split\Noted;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamLine;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamPasses;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamVerdicts;
use NightWorksIO\MutationGate\Core\Cost\Step;
use NightWorksIO\MutationGate\Core\Cost\StepTime;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Tests\Support\Mutations;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use Pest\Mutate\Event\Facade;
use Pest\Mutate\MutationTest;
use Pest\Mutate\Support\MutationTestResult;

afterEach(function (): void {
    putenv(GateVariable::Results->value);
    Scratch::sweep();
});

it('gives a mutant settled before the second pass its result once, the rest once every pass ended, and writes how many are left to their own runs and how the forks\' states compared', function (): void {
    $directory = Scratch::directory();
    $streamed = sprintf('%s/streamed.jsonl', $directory);
    file_put_contents($streamed, implode('', [
        StreamLine::parent('T::one', passed: true, seconds: 0.1),
        StreamLine::child('early', 'T::one', failed: true, seconds: 0.1),
        StreamLine::child('late', 'T::one', failed: true, seconds: 0.1),
        StreamLine::state('late', 'T::one', child: false, digest: 'a'),
        StreamLine::state('late', 'T::one', child: true, digest: 'a'),
    ]));
    $verdicts = StreamVerdicts::none()->reading($streamed);
    $results = sprintf('%s/results.jsonl', $directory);
    putenv(sprintf('%s=%s', GateVariable::Results->value, $results));
    $early = new MutationTest(Mutations::mutation('src/Money.php', 'early', 11, sprintf('%s/early.php', $directory)));
    $late = new MutationTest(Mutations::mutation('src/Money.php', 'late', 12, sprintf('%s/late.php', $directory)));
    $own = new MutationTest(Mutations::mutation('src/Money.php', 'own', 13, sprintf('%s/own.php', $directory)));
    $giving = new Giving(
        ['early' => $early, 'late' => $late, 'own' => $own],
        ['early' => ['T::one'], 'late' => ['T::one'], 'own' => ['T::never']],
    );
    $events = new ReflectionProperty(Facade::class, 'instance');
    $held = $events->getValue();
    $events->setValue(null, null);

    try {
        $giving->to($verdicts, ['early' => $early]);
        $before = [$early->result(), $late->result()];
        $giving->ended($verdicts, ['early' => $early], $results, 1.0);
    } finally {
        $events->setValue(null, $held);
    }

    $killed = sprintf("%skilled T%%3A%%3Aone 0 - -\n", KillerFile::streamed());

    expect($before)->toBe([MutationTestResult::Tested, MutationTestResult::None])
        ->and($late->result())->toBe(MutationTestResult::Tested)
        ->and(Noted::taken(KillerFile::beside($results, $early->mutation->modifiedSourcePath)))->toBe($killed)
        ->and(Noted::taken(KillerFile::beside($results, $late->mutation->modifiedSourcePath)))->toBe($killed)
        ->and((string) file_get_contents($results))->toContain(
            RecordLine::counts(StreamCounts::none()->withForkStates(1, 1)->withOwnRuns('not-passed', 1)),
        )
        ->and(array_map(
            static fn(StepTime $step): array => [$step->step(), $step->count()],
            [...StreamPasses::within($results, StepTime::of(Step::Mutation, Seconds::of(0.0), Seconds::of(100.0)))],
        ))->toBe([[Step::OwnRuns, 1]]);
});
