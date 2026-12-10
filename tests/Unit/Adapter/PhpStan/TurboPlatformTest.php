<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\PhpStan\TurboPlatform;
use NightWorksIO\MutationGate\Core\Local\System;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Tests\Support\Scratch;

afterEach(function (): void {
    Scratch::sweep();
});

it('names the platform PHPStan builds its turbo extension for by the machine, its OS family and its C library', function (string $uname, System $system, bool $musl, string $platform): void {
    expect(TurboPlatform::named($uname, $system, $musl))->toBe($platform);
})->with([
    'an Intel Linux on glibc' => ['x86_64', System::Linux, false, 'linux-gnu-x86_64'],
    'an amd64 Linux on musl' => ['AMD64', System::Linux, true, 'linux-musl-x86_64'],
    'an ARM Linux' => ['aarch64', System::Linux, false, 'linux-gnu-arm64'],
    'an ARM Linux on musl' => ['arm64', System::Linux, true, 'linux-musl-arm64'],
    'an ARM Mac' => ['arm64', System::Darwin, false, 'macos-arm64'],
    'an Intel Mac' => ['x86_64', System::Darwin, false, ''],
    'an Intel Windows' => ['AMD64', System::Windows, false, 'windows-x86_64'],
    'an ARM Windows' => ['arm64', System::Windows, false, ''],
    'another system' => ['amd64', System::Other, false, ''],
    'another machine' => ['riscv64', System::Linux, false, ''],
    'another machine, named in capitals' => ['RISCV64', System::Linux, false, ''],
]);

it('tells a Linux that links against musl by the musl loader for its machine among its libraries', function (string $library, string $uname, bool $musl): void {
    $libraries = sprintf('%s/lib', Scratch::directory());
    Scratch::write($libraries, $library, 'a library');

    expect(TurboPlatform::linksMusl($libraries, $uname))->toBe($musl);
})->with([
    'musl on x86_64' => ['ld-musl-x86_64.so.1', 'x86_64', true],
    'musl on aarch64' => ['ld-musl-aarch64.so.1', 'aarch64', true],
    'musl, of another machine' => ['ld-musl-aarch64.so.1', 'x86_64', false],
    'glibc' => ['ld-linux-x86-64.so.2', 'x86_64', false],
    'no loader' => ['libc.so.6', 'x86_64', false],
]);

it('names this machine\'s platform where its build is asked for, and none where it is not', function (): void {
    expect([TurboPlatform::asked(asked: true), TurboPlatform::asked(asked: false)])->toEqual([TurboPlatform::here(), NotGiven::value()]);
});
