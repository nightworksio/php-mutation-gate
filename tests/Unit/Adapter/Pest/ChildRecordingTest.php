<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\ChildRecording;
use NightWorksIO\MutationGate\Core\Runner\IniPath;
use NightWorksIO\MutationGate\Tests\Support\GateEnvironment;
use NightWorksIO\MutationGate\Tests\Support\Scratch;

beforeEach(function (): void {
    GateEnvironment::clear();
});

afterEach(function (): void {
    ChildRecording::forget();
    GateEnvironment::restore();
    Scratch::sweep();
});

/**
 * Runs what recordings put off to the end of the process, and what that puts off in turn.
 *
 * @param ArrayObject<int, Closure(): mixed> $ends
 */
function childRecordingEnded(ArrayObject $ends): void
{
    for ($at = 0; $at < $ends->count(); ++$at) {
        $end = $ends[$at] ?? null;

        if ($end instanceof Closure) {
            $end();
        }
    }
}

/**
 * What each whole file of lines in a directory holds.
 *
 * @return list<mixed>
 */
function childRecordingRead(string $directory): array
{
    $files = glob(sprintf('%s/*.json', $directory));

    return array_map(
        static fn(string $file): mixed => json_decode((string) file_get_contents($file), associative: true),
        $files === false ? [] : $files,
    );
}

it('records nothing for a process no test named, one named nothing, or one that measures itself', function (): void {
    $started = new ArrayObject();
    $driver = static function () use ($started): Closure {
        $started->append('started');

        return static fn(): array => [];
    };
    $atEnd = static function (Closure $end) use ($started): void {
        $started->append($end);
    };

    expect([
        ChildRecording::recordingThrough(into: '/nowhere', test: false, arguments: [], driver: $driver, atEnd: $atEnd),
        ChildRecording::recordingThrough('/nowhere', '', [], $driver, $atEnd),
        ChildRecording::recordingThrough('/nowhere', 'T::a', ['pest', '--coverage-php=elsewhere.php'], $driver, $atEnd),
        ChildRecording::recording('/nowhere'),
    ])->toBe([false, false, false, false])
        ->and($started->count())->toBe(0);
});

it('starts the driver once a process, and writes the lines it collects once to each recording\'s directory as its test\'s', function (): void {
    $root = Scratch::directory();
    [$first, $second] = [sprintf('%s/first', $root), sprintf('%s/second', $root)];
    mkdir($first);
    mkdir($second);
    $started = new ArrayObject();
    $driver = static function () use ($started): Closure {
        $started->append('started');

        return static fn(): array => ['/p/F.php' => [3 => 1, 4 => -1, 5 => 0, 6 => 1], '/p/G.php' => [1 => -1], '/p/H.php' => 'none'];
    };
    $ends = new ArrayObject();
    $atEnd = static function (Closure $end) use ($ends): void {
        $ends->append($end);
    };

    $recorded = [
        ChildRecording::recordingThrough($first, 'T::a', ['pest'], $driver, $atEnd),
        ChildRecording::recordingThrough($second, 'T::b', [], $driver, $atEnd),
    ];
    $before = [childRecordingRead($first), $ends->count()];
    childRecordingEnded($ends);

    expect($recorded)->toBe([true, true])
        ->and($started->count())->toBe(1)
        ->and($before)->toBe([[], 1])
        ->and($ends->count())->toBe(2)
        ->and(childRecordingRead($first))->toBe([['test' => 'T::a', 'lines' => ['/p/F.php' => [3, 6]]]])
        ->and(childRecordingRead($second))->toBe([['test' => 'T::b', 'lines' => ['/p/F.php' => [3, 6]]]])
        ->and(glob(sprintf('%s/*.part', $first)))->toBe([]);
});

it('records nothing where no driver is on, and starts one at the next recording', function (): void {
    $root = Scratch::directory();
    $ends = new ArrayObject();
    $atEnd = static function (Closure $end) use ($ends): void {
        $ends->append($end);
    };
    $off = static fn(): false => false;
    $on = static fn(): Closure => static fn(): array => [];

    expect(ChildRecording::recordingThrough($root, 'T::a', [], $off, $atEnd))->toBeFalse()
        ->and(ChildRecording::recordingThrough($root, 'T::a', [], $on, $atEnd))->toBeTrue();
});

it('writes nothing for a process that ran no line', function (): void {
    $root = Scratch::directory();
    ChildRecording::written($root, 'T::a', ['/p/F.php' => [3 => -1]]);
    ChildRecording::written($root, 'T::a', []);

    expect(glob(sprintf('%s/*', $root)))->toBe([]);
});

it('starts a driver only where pcov is on', function (): void {
    $collect = static fn(): array => [];
    $started = static fn(): Closure => $collect;

    expect([
        ChildRecording::driverOf('1', $started),
        ChildRecording::driverOf('0', $started),
        ChildRecording::driverOf('', $started),
        ChildRecording::driverOf(enabled: false, started: $started),
    ])->toBe([$collect, false, false, false]);
});

it('starts pcov, and collects the lines run after it started', function (): void {
    $collect = ChildRecording::driver();
    $plain = IniPath::isPlain('after');
    $collected = $collect instanceof Closure ? $collect() : [];

    expect($plain)->toBeTrue()
        ->and($collected[(string) new ReflectionClass(IniPath::class)->getFileName()] ?? [])->not->toBe([]);
})->skip(fn(): bool => ini_get('pcov.enabled') !== '1', 'pcov is off');

it('records nothing for a process a test started that measures its own coverage, as its command line says', function (): void {
    putenv(sprintf('%s=T::a', ChildRecording::TEST));
    $given = $_SERVER['argv'] ?? [];
    $_SERVER['argv'] = ['pest', '--coverage-php=elsewhere.php'];
    $recorded = ChildRecording::recording(Scratch::directory());
    $_SERVER['argv'] = $given;

    expect($recorded)->toBeFalse();
});
