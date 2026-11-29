<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamPace;
use NightWorksIO\MutationGate\Adapter\Pest\Split\StreamSettings;
use NightWorksIO\MutationGate\Core\Config\StreamChildren;

it('paces a stream by its parent\'s deadline, every other part as it stands', function (): void {
    expect(StreamPace::paced())->toEqual(new StreamPace(on: true))
        ->and(StreamPace::paced()->on)->toBeTrue()
        ->and(new StreamPace()->on)->toBeFalse();
});

it('gives settings that name no pace the paced one, and keeps a pace they name', function (): void {
    $named = new StreamPace(on: false, partsPerProcess: 7);

    expect(StreamSettings::of(enabled: true, children: StreamChildren::Cores, changeCheck: true, killersFirst: true)->pace())->toEqual(StreamPace::paced())
        ->and(StreamSettings::off()->pace())->toEqual(StreamPace::paced())
        ->and(StreamSettings::of(enabled: true, children: 2, changeCheck: true, killersFirst: true, pace: $named)->pace())->toBe($named);
});
