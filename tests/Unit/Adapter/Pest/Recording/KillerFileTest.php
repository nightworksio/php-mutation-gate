<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\Recording\KillerFile;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\Placed;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\RecordEvent;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\RecordLine;
use NightWorksIO\MutationGate\Adapter\Pest\Split\Noted;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Tests\Support\Mutations;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use Pest\Mutate\MutationTest;

afterEach(function (): void {
    Scratch::sweep();
});

/** A killer at the second place of its process's order, in the process with id 7. */
function secondPlace(): Placed
{
    return Placed::at(2, hash('sha256', 'order'), 7);
}

it('keeps each mutated copy\'s killers in a file of its own beside the results, which one pattern matches', function (): void {
    $results = sprintf('%s/results.jsonl', Scratch::directory());
    $first = KillerFile::beside($results, '/tmp/mutations/a.php');
    $second = KillerFile::beside($results, '/tmp/mutations/b.php');
    file_put_contents($first, '');
    file_put_contents($second, '');

    expect($first)->toBe(sprintf('%s.%s.killers', $results, hash('sha256', '/tmp/mutations/a.php')))
        ->and($second)->not->toBe($first)
        ->and(glob(KillerFile::everyBeside($results)))->toEqualCanonicalizing([$first, $second]);
});

it('writes a test on a line of its own after its record, with a line break in its name kept on it, then where it stood', function (): void {
    expect(KillerFile::line(RecordEvent::Killed, 'P\Tests\MoneySpec::__pest_evaluable_it_adds', secondPlace()))
        ->toBe(sprintf("killed P%%5CTests%%5CMoneySpec%%3A%%3A__pest_evaluable_it_adds 7 2 %s\n", hash('sha256', 'order')))
        ->and(KillerFile::line(RecordEvent::Errored, "Tests\\LegacySpec::testAdds with data set \"a\nb\"", Placed::unplaced(7)))
        ->toBe("errored Tests%5CLegacySpec%3A%3AtestAdds%20with%20data%20set%20%22a%0Ab%22 7 - -\n");
});

it('takes the record of every line, the preload, each test and the count, in the order written, and removes the file', function (): void {
    $file = sprintf('%s/results.jsonl.abc.killers', Scratch::directory());
    file_put_contents($file, sprintf(
        '%s%s%s%s',
        KillerFile::preloaded(),
        KillerFile::line(RecordEvent::Errored, 'P\Tests\MoneySpec::first', secondPlace()),
        KillerFile::line(RecordEvent::Killed, "Tests\\LegacySpec::testAdds#(1)\na", Placed::unplaced(7)),
        KillerFile::ran(12),
    ));

    expect(KillerFile::taken($file, '/m/a.php'))->toBe([
        RecordLine::marked('/m/a.php', RecordEvent::Preloaded),
        RecordLine::errored('/m/a.php', 'P\Tests\MoneySpec::first', secondPlace()),
        RecordLine::killed('/m/a.php', "Tests\\LegacySpec::testAdds#(1)\na", Placed::unplaced(7)),
        RecordLine::ran('/m/a.php', 12),
    ])->and(is_file($file))->toBeFalse();
});

it('takes each mark a run notes of a mutant alone, of a split stream and of its shard\'s part of the test files, as its record', function (RecordEvent $event): void {
    $file = sprintf('%s/results.jsonl.abc.killers', Scratch::directory());
    file_put_contents($file, KillerFile::marked($event));

    expect(KillerFile::marked($event))->toBe(sprintf("%s\n", $event->value))
        ->and(KillerFile::taken($file, '/m/a.php'))->toBe([RecordLine::marked('/m/a.php', $event)]);
})->with([RecordEvent::Streamed, RecordEvent::SecondPass, RecordEvent::Preloaded, RecordEvent::Unreached, RecordEvent::OwnedPart, RecordEvent::OtherPart]);

it('takes the test a stream stopped a child of the mutant in as its record', function (): void {
    $file = sprintf('%s/results.jsonl.abc.killers', Scratch::directory());
    $test = "Tests\\MoneyTest::adds with data set \"a b\"";
    file_put_contents($file, sprintf('%s%s', KillerFile::streamed(), KillerFile::line(RecordEvent::Overran, $test, Placed::unplaced(0))));

    expect(KillerFile::taken($file, '/m/a.php'))->toBe([
        RecordLine::marked('/m/a.php', RecordEvent::Streamed),
        RecordLine::marked('/m/a.php', RecordEvent::Overran, TestId::of($test)),
    ])->and(RecordLine::marked('/m/a.php', RecordEvent::Overran, TestId::of('T::one')))
        ->toBe(sprintf("%s\n", json_encode(['event' => 'child-overran', 'mutated' => '/m/a.php', 'test' => 'T::one'], JSON_UNESCAPED_SLASHES)));
});

it('writes the line that says a split stream judged the mutant in its second pass', function (): void {
    expect(KillerFile::secondPass())->toBe(KillerFile::marked(RecordEvent::SecondPass))
        ->and(KillerFile::streamed())->toBe(KillerFile::marked(RecordEvent::Streamed));
});

it('takes what Pest\'s own process noted of a mutant ahead of what its own process wrote, once, with no file written for the notes', function (): void {
    $results = sprintf('%s/results.jsonl', Scratch::directory());
    putenv(sprintf('MUTATION_GATE_RESULTS=%s', $results));
    $test = new MutationTest(Mutations::mutation('src/Money.php', 'noted', 11, '/m/a.php'));
    $file = KillerFile::beside($results, '/m/a.php');

    try {
        Noted::of($test, KillerFile::marked(RecordEvent::OwnedPart));
    } finally {
        putenv('MUTATION_GATE_RESULTS');
    }

    $noted = is_file($file);
    file_put_contents($file, KillerFile::ran(3));

    expect($noted)->toBeFalse()
        ->and(KillerFile::taken($file, '/m/a.php'))->toBe([
            RecordLine::marked('/m/a.php', RecordEvent::OwnedPart),
            RecordLine::ran('/m/a.php', 3),
        ])
        ->and(KillerFile::taken($file, '/m/a.php'))->toBe([]);

    Noted::of($test, KillerFile::marked(RecordEvent::Unreached));

    expect(Noted::taken($file))->toBe('');
});

it('takes no record from a line that names no test as failed or errored, nor no place it writes, nor from a count that is no whole number', function (): void {
    $file = sprintf('%s/results.jsonl.abc.killers', Scratch::directory());
    file_put_contents($file, "{\"mutated\":\"/m/a.php\"}\n\nplanned P%5CTests\nran\nran -1\nran 2x\nkilled\nkilled T 7\nkilled T x - -\nkilled T 7 2 -\nkilled T 7 - abc\nkilled  7 - -\nerrored T 7\nerrored T x - -\n");

    expect(KillerFile::taken($file, '/m/a.php'))->toBe([RecordLine::killed('/m/a.php', '', Placed::unplaced(7))]);
});

it('takes no record from a last line with no line break after it, as a process stopped while it wrote leaves one', function (): void {
    $file = sprintf('%s/results.jsonl.abc.killers', Scratch::directory());
    file_put_contents($file, sprintf('%skilled P%%5CTests%%5CMon', KillerFile::line(RecordEvent::Killed, 'P\Tests\MoneySpec::first', secondPlace())));
    $whole = sprintf('%s/results.jsonl.def.killers', Scratch::directory());
    file_put_contents($whole, sprintf('%s%s', KillerFile::preloaded(), mb_rtrim(KillerFile::ran(3))));

    expect(KillerFile::taken($file, '/m/a.php'))->toBe([RecordLine::killed('/m/a.php', 'P\Tests\MoneySpec::first', secondPlace())])
        ->and(KillerFile::taken($whole, '/m/a.php'))->toBe([RecordLine::marked('/m/a.php', RecordEvent::Preloaded)]);
});

it('takes no record where there is no file', function (): void {
    expect(KillerFile::taken(sprintf('%s/results.jsonl.abc.killers', Scratch::directory()), '/m/a.php'))->toBe([]);
});

it('writes how many tests the process was to run and the digest of their order, and takes it as a record, past a malformed one', function (): void {
    $order = hash('sha256', 'whole');
    $file = sprintf('%s/results.jsonl.abc.killers', Scratch::directory());
    file_put_contents($file, sprintf("%sordered 3\nordered x %s\nordered 3 abc\nordered -1 %s\n%s", KillerFile::ordered(3, $order), $order, $order, KillerFile::ordered(0, $order)));

    expect(KillerFile::ordered(3, $order))->toBe(sprintf("ordered 3 %s\n", $order))
        ->and(KillerFile::taken($file, '/m/a.php'))->toBe([RecordLine::ordered('/m/a.php', 3, $order), RecordLine::ordered('/m/a.php', 0, $order)]);
});
