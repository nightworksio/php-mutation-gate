<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Format\Gzip;
use NightWorksIO\MutationGate\Core\Format\JsonText;
use NightWorksIO\MutationGate\Core\Proof\GateRelease;
use NightWorksIO\MutationGate\Core\Proof\Ledger;
use NightWorksIO\MutationGate\Core\Proof\LedgerFile;
use NightWorksIO\MutationGate\Core\Proof\Timing;
use NightWorksIO\MutationGate\Core\Proof\Timings;
use NightWorksIO\MutationGate\Core\Time\Seconds;
use NightWorksIO\MutationGate\Tests\Support\Gunzipped;
use NightWorksIO\MutationGate\Tests\Support\Moment;

$data = static function (): array {
    $data = json_decode(Gunzipped::of(LedgerFile::encode(Ledger::empty())), associative: true);

    return is_array($data) ? $data : [];
};
$written = static fn(array $file): string => Gzip::pack(JsonText::compact($file));

it('writes the gate that measured each timing, reads it back, and reads none from an entry that names none', function (): void {
    $measured = Timing::of(Path::of('src/Money.php'), Seconds::of(12.4), 'pest', Moment::at('2026-09-29T20:48:17Z'))
        ->measuredBy(GateRelease::spelt('nightworksio/mutation-gate 1.2.0'));
    $unnamed = Timing::of(Path::of('src/Tax.php'), Seconds::of(3.0), 'pest', $measured->at());
    $read = LedgerFile::decode(LedgerFile::encode(Ledger::empty()->withTimings(Timings::of($measured, $unnamed))));
    $gates = [];

    foreach ($read->timings() as $timing) {
        $gates[$timing->unit()->value()] = $timing->gate()->value();
    }

    expect($gates)->toBe(['src/Money.php' => 'nightworksio/mutation-gate 1.2.0', 'src/Tax.php' => '']);
});

it('drops a timing that is not well formed and keeps a timing of no time at all', function () use ($data, $written): void {
    $file = $data();
    $file['timings'] = [
        'src/Negative.php' => ['seconds' => -0.5, 'runner' => 'pest', 'at' => '2026-09-29T20:00:00Z', 'wholeUnit' => true],
        'src/Text.php' => ['seconds' => 'long', 'runner' => 'pest', 'at' => '2026-09-29T20:00:00Z', 'wholeUnit' => true],
        'src/NoRunner.php' => ['seconds' => 1.0, 'at' => '2026-09-29T20:00:00Z', 'wholeUnit' => true],
        'src/NoInstant.php' => ['seconds' => 1.0, 'runner' => 'pest', 'at' => 'yesterday', 'wholeUnit' => true],
        'src/Nothing.php' => ['seconds' => 0.0, 'runner' => 'pest', 'at' => '2026-09-29T20:00:00Z', 'wholeUnit' => true],
    ];

    expect(iterator_to_array(LedgerFile::decode($written($file))->timings(), preserve_keys: false))
        ->toEqual([Timing::of(Path::of('src/Nothing.php'), Seconds::of(0.0), 'pest', Moment::at('2026-09-29T20:00:00Z'))]);
});

it('drops a timing a gate learned before it learned whole units, and one whose mark is not true', function () use ($data, $written): void {
    $file = $data();
    $file['timings'] = [
        'plugins/default/src/Argument.php' => [
            'seconds' => 0.807,
            'runner' => 'pest',
            'at' => '2026-12-11T22:03:44Z',
            'measuredBy' => 'dev-main 9ff77ed08726fee588754e7eb4c359f73acf9bef',
        ],
        'src/Text.php' => ['seconds' => 1.0, 'runner' => 'pest', 'at' => '2026-12-14T00:00:00Z', 'wholeUnit' => 'yes'],
        'src/False.php' => ['seconds' => 1.0, 'runner' => 'pest', 'at' => '2026-12-14T00:00:00Z', 'wholeUnit' => false],
        'src/Core/Php/PhpFile.php' => ['seconds' => 13824.0, 'runner' => 'pest', 'at' => '2026-12-14T00:00:00Z', 'wholeUnit' => true],
    ];

    expect(iterator_to_array(LedgerFile::decode($written($file))->timings(), preserve_keys: false))
        ->toEqual([Timing::of(Path::of('src/Core/Php/PhpFile.php'), Seconds::of(13824.0), 'pest', Moment::at('2026-12-14T00:00:00Z'))]);
});
