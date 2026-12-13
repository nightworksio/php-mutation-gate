<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\Recording\RecordLine;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\StreamCounts;
use NightWorksIO\MutationGate\Adapter\Pest\Split\CountsLine;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamLine;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamVerdicts;
use NightWorksIO\MutationGate\Tests\Support\Scratch;

afterEach(function (): void {
    Scratch::sweep();
});

/** What a stream's results file holding these lines tells the verdicts read from it. */
function countsRead(string $directory, string ...$lines): StreamVerdicts
{
    $file = sprintf('%s/stream-%d.jsonl', $directory, count($lines));
    file_put_contents($file, implode('', $lines));

    return StreamVerdicts::none()->reading($file);
}

it('writes what the streams counted to the end of the results the gate names, and nothing where they counted nothing or no file is named', function (): void {
    $directory = Scratch::directory();
    $results = sprintf('%s/results.jsonl', $directory);
    $counted = countsRead(
        $directory,
        StreamLine::parent('T::one', passed: true, seconds: 0.1),
        StreamLine::fallback('T::one'),
        StreamLine::state('m', 'T::one', child: false, digest: 'a'),
        StreamLine::state('m', 'T::one', child: true, digest: 'a'),
    );
    $counted->runsItsOwn('a', ['T::one']);
    $counted->runsItsOwn('b', ['T::two']);

    CountsLine::writtenFor(countsRead($directory), $results);
    CountsLine::writtenFor($counted, results: false);
    CountsLine::writtenFor($counted, '');
    $none = is_file($results);
    file_put_contents($results, "{\"event\":\"end\"}\n");
    CountsLine::writtenFor($counted, $results);

    expect($none)->toBeFalse()
        ->and(file_get_contents($results))->toBe(sprintf("{\"event\":\"end\"}\n%s", RecordLine::counts(
            StreamCounts::none()->withForkStates(1, 1)->withOwnRuns('forked-nothing', 1)->withOwnRuns('not-passed', 1),
        )));
});
