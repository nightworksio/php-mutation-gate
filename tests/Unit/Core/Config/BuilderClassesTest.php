<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Config\Gate;
use NightWorksIO\MutationGate\Config\Runner;
use NightWorksIO\MutationGate\Core\Config\BuilderClasses;
use NightWorksIO\MutationGate\Core\File\Glob;
use NightWorksIO\MutationGate\Core\Local\CpuProfile;
use NightWorksIO\MutationGate\Core\Local\MacosClass;
use NightWorksIO\MutationGate\Core\Local\OnBattery;
use NightWorksIO\MutationGate\Core\Local\Priority;
use NightWorksIO\MutationGate\Core\Local\WindowsClass;
use NightWorksIO\MutationGate\Core\Local\WorkerShare;
use NightWorksIO\MutationGate\Core\Runner\MemoryCap;
use NightWorksIO\MutationGate\Core\Runner\MemoryUnit;
use NightWorksIO\MutationGate\Core\Runner\Version;
use NightWorksIO\MutationGate\Core\Runner\Withheld;
use NightWorksIO\MutationGate\Core\Runner\Workers;
use NightWorksIO\MutationGate\Core\Serve\ServeStart;

it('holds every class of the builder and each value of the core a config names, and no other class', function (): void {
    foreach ([Gate::class, Runner::class, 'NightWorksIO\MutationGate\Config\Anything', Glob::class, MemoryCap::class, MemoryUnit::class, ServeStart::class, Withheld::class, Workers::class] as $class) {
        expect(BuilderClasses::holds($class))->toBeTrue();
    }

    foreach ([Version::class, 'NightWorksIO\MutationGate\ConfigX\Gate', 'Acme\Config\Gate', 'Glob', 'SplFileObject'] as $class) {
        expect(BuilderClasses::holds($class))->toBeFalse();
    }
});

it('holds each class a local run\'s settings are written with', function (string $class): void {
    expect(BuilderClasses::holds($class))->toBeTrue();
})->with([
    CpuProfile::class,
    MacosClass::class,
    OnBattery::class,
    Priority::class,
    WindowsClass::class,
    WorkerShare::class,
]);

it('names only classes that exist, each by its namespace', function (): void {
    $missing = [];

    foreach (BuilderClasses::CLASSES as $short => $namespace) {
        $class = sprintf('%s\\%s', $namespace, $short);
        $missing = class_exists($class) ? $missing : [...$missing, $class];
    }

    expect($missing)->toBe([]);
});

it('names every class of the builder by its namespace, the interface they share aside', function (): void {
    $builder = [];
    $files = glob(sprintf('%s/../../../../src/Config/*.php', __DIR__));

    foreach (is_array($files) ? $files : [] as $file) {
        $class = sprintf('%s\\%s', BuilderClasses::BUILDER, basename($file, '.php'));
        $builder = interface_exists($class) ? $builder : [...$builder, basename($file, '.php')];
    }

    expect($builder)->not->toBe([])
        ->and(array_keys(array_filter(BuilderClasses::CLASSES, static fn(string $namespace): bool => $namespace === BuilderClasses::BUILDER)))
        ->toEqualCanonicalizing($builder);
});
