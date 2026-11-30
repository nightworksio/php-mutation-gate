<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\RaceParts;
use NightWorksIO\MutationGate\Core\Coverage\TestDurations;
use NightWorksIO\MutationGate\Core\Coverage\TimedTest;
use NightWorksIO\MutationGate\Core\Test\TestId;
use NightWorksIO\MutationGate\Core\Test\TestIds;

it('deals covering tests to as many parts as its share, fastest first, an untimed test after every timed one', function (): void {
    $covering = TestIds::of(TestId::of('T::slow'), TestId::of('T::untimed'), TestId::of('T::fast'), TestId::of('T::middle'));
    $times = TestDurations::none()->with(TimedTest::of('T::slow', 40.0), TimedTest::of('T::fast', 0.1), TimedTest::of('T::middle', 2.0));

    expect(RaceParts::dealt($covering, $times, 2))->toEqual([
        TestIds::of(TestId::of('T::fast'), TestId::of('T::slow')),
        TestIds::of(TestId::of('T::middle'), TestId::of('T::untimed')),
    ])->and(RaceParts::dealt($covering, $times, 9))->toEqual([
        TestIds::of(TestId::of('T::fast')),
        TestIds::of(TestId::of('T::middle')),
        TestIds::of(TestId::of('T::slow')),
        TestIds::of(TestId::of('T::untimed')),
    ]);
});

it('deals no part where its share or the covering tests are under two', function (): void {
    $covering = TestIds::of(TestId::of('T::slow'), TestId::of('T::fast'));
    $times = TestDurations::none();

    expect(RaceParts::dealt($covering, $times, 1))->toBe([])
        ->and(RaceParts::dealt(TestIds::of(TestId::of('T::only')), $times, 4))->toBe([])
        ->and(RaceParts::dealt($covering, $times, 2))->toHaveCount(2);
});
