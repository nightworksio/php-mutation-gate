<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Coverage\CoveredLine;
use NightWorksIO\MutationGate\Core\Coverage\LineTests;
use NightWorksIO\MutationGate\Core\Coverage\PlacedLine;
use NightWorksIO\MutationGate\Core\File\Line;
use NightWorksIO\MutationGate\Core\File\Lines;
use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;
use NightWorksIO\MutationGate\Tests\Support\Growth;

/**
 * Every line as its file, number and the ids of its tests.
 *
 * @return list<array{string, int, list<string>}>
 */
function lineTestsRead(LineTests $lines): array
{
    $read = [];

    foreach ($lines->lines() as $line) {
        $read[] = [$line->file()->value(), $line->line(), [...$line]];
    }

    return $read;
}

describe('LineTests', function (): void {
    $makeMoney = static fn(): Path => Path::of('src/Money.php');

    $makeTests = static fn(): TestIds => TestIds::of(TestId::of('A::a'), TestId::of('B::b'), TestId::of('C::c'));

    it('holds lines placed as a map\'s file lists them, a line placed twice holding the tests of both, each once', function () use ($makeMoney, $makeTests): void {
        $money = $makeMoney();
        $tests = $makeTests();

        $lines = LineTests::placed(
            $tests,
            PlacedLine::of($money, 3, 0, 2),
            PlacedLine::of($money, 3, 2, 1),
            PlacedLine::of($money, 4, 1, 1),
        );

        expect(lineTestsRead($lines))->toBe([
            ['src/Money.php', 3, ['A::a', 'C::c', 'B::b']],
            ['src/Money.php', 4, ['B::b']],
        ])->and($lines->tests())->toEqual($tests);
    });

    it('holds a line placed with no test as missed, and never one some test also covers', function () use ($makeMoney, $makeTests): void {
        $money = $makeMoney();
        $tests = $makeTests();

        $lines = LineTests::placed(
            $tests,
            PlacedLine::of($money, 5),
            PlacedLine::of($money, 6),
            PlacedLine::of($money, 6, 0),
        );

        expect($lines->setsOn($money)->missed())->toEqual(Lines::of(Line::of(5)))
            ->and($lines->setsOn($money)->lines())->toEqual(Lines::of(Line::of(6)))
            ->and(lineTestsRead($lines))->toBe([['src/Money.php', 6, ['A::a']], ['src/Money.php', 5, []]]);
    });

    it('places each test where it is first read, as a map\'s file would list it', function () use ($makeMoney): void {
        $money = $makeMoney();

        $read = LineTests::of(
            CoveredLine::of($money, 3, 'B::b', 'A::a'),
            CoveredLine::of($money, 4, 'A::a', 'C::c'),
            CoveredLine::of($money, 3, 'C::c', 'B::b'),
        );

        expect($read)->toEqual(LineTests::placed(
            TestIds::of(TestId::of('B::b'), TestId::of('A::a'), TestId::of('C::c')),
            PlacedLine::of($money, 3, 0, 1, 2),
            PlacedLine::of($money, 4, 1, 2),
        ));
    });

    it('knows a test once, after those it knew, and covers a line with it once', function () use ($makeMoney, $makeTests): void {
        $money = $makeMoney();
        $tests = $makeTests();

        $lines = LineTests::placed($tests, PlacedLine::of($money, 3, 1))
            ->knowing(TestId::of('B::b'), TestId::of('D::d'), TestId::of('D::d'))
            ->covered($money, Line::of(3), TestId::of('B::b'))
            ->covered($money, Line::of(3), TestId::of('D::d'));

        expect(lineTestsRead($lines))->toBe([['src/Money.php', 3, ['B::b', 'D::d']]])
            ->and(count($lines->tests()))->toBe(4);
    });

    it('names each covered line\'s set, and reads a set back as its tests, each once, in byte order of their ids', function () use ($makeMoney): void {
        $money = $makeMoney();
        $tests = TestIds::of(TestId::of('C::c'), TestId::of('A::a'), TestId::of('B::b'));

        $sets = LineTests::placed(
            $tests,
            PlacedLine::of($money, 3, 0, 2),
            PlacedLine::of($money, 3, 2, 1),
            PlacedLine::of($money, 4, 1),
        )->setsOn($money);

        $read = [];

        foreach ($sets as $number => $set) {
            $read[$number] = array_map(static fn(TestId $test): string => $test->value(), [...$sets->testsOf($set)]);
        }

        expect($read)->toBe([3 => ['A::a', 'B::b', 'C::c'], 4 => ['A::a']]);
    });

    it('names one set for the lines of one set of tests, however each was placed, in line order', function () use ($makeMoney): void {
        $money = $makeMoney();
        $tests = TestIds::of(TestId::of('C::c'), TestId::of('A::a'), TestId::of('B::b'));

        $sets = LineTests::placed(
            $tests,
            PlacedLine::of($money, 4, 2, 0, 2),
            PlacedLine::of($money, 3, 0, 2),
        )->setsOn($money);
        $named = [];

        foreach ($sets as $number => $set) {
            $named[$number] = $set->name();
        }

        expect(array_keys($named))->toBe([3, 4])
            ->and($named[3] ?? '')->toBe($named[4] ?? 'none');
    });

    it('holds covered lines in time linear in how many tests they name, however many tests there are', function (): void {
        $holding = static function (int $size): Closure {
            $covered = array_map(
                static fn(int $line): CoveredLine => CoveredLine::of(Path::of('src/A.php'), $line, ...array_map(
                    static fn(int $test): string => sprintf('T%d::t', ($line + $test) % $size),
                    range(1, 8),
                )),
                range(1, $size),
            );

            return static fn(): int => count(LineTests::of(...$covered)->tests());
        };

        expect($holding(10)())->toBe(10)
            ->and(Growth::of(500, $holding))->toBeLessThan(Growth::LINEAR);
    });
})->group('holds:src/Core/Coverage/LineTests.php');

it('names the tests that ran a span of lines in the order of the lines, whatever order the lines were covered in', function (): void {
    $file = Path::of('src/Money.php');
    $lines = LineTests::none()
        ->covered($file, Line::of(9), TestId::of('MoneyTest::last'))
        ->covered($file, Line::of(3), TestId::of('MoneyTest::first'))
        ->covered($file, Line::of(5), TestId::of('MoneyTest::middle'));
    $running = static fn(int $from, int $to): array => array_map(
        static fn(TestId $test): string => $test->value(),
        [...$lines->running($file, Line::of($from), Line::of($to))],
    );

    expect($running(1, 2000))->toBe(['MoneyTest::first', 'MoneyTest::middle', 'MoneyTest::last'])
        ->and($running(3, 5))->toBe(['MoneyTest::first', 'MoneyTest::middle'])
        ->and($running(4, 9))->toBe(['MoneyTest::middle', 'MoneyTest::last'])
        ->and($running(6, 8))->toBe([])
        ->and($running(5, 5))->toBe(['MoneyTest::middle'])
        ->and($running(4, PHP_INT_MAX))->toBe(['MoneyTest::middle', 'MoneyTest::last']);
});

it('answers the tests of a span in the order of its lines, whatever order they were held in', function (): void {
    $file = Path::of('src/A.php');
    $lines = LineTests::of(
        CoveredLine::of($file, 20, 'Last::t'),
        CoveredLine::of($file, 5, 'Third::t'),
        CoveredLine::of($file, 3, 'First::t'),
        CoveredLine::of($file, 4, 'Second::t'),
    );
    $ids = static fn(TestIds $tests): array => array_map(static fn(TestId $id): string => $id->value(), [...$tests]);

    expect($ids($lines->running($file, Line::of(1), Line::of(30))))->toBe(['First::t', 'Second::t', 'Third::t', 'Last::t'])
        ->and($ids($lines->running($file, Line::of(3), Line::of(5))))->toBe(['First::t', 'Second::t', 'Third::t']);
})->group('holds:src/Core/Coverage/LineTests.php');
