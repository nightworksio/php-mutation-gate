<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\PhpStan\TurboPlatform;
use NightWorksIO\MutationGate\Core\Local\System;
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

it('tells a Linux that links against musl by a musl loader among its libraries', function (string $library, bool $musl): void {
    $libraries = sprintf('%s/lib', Scratch::directory());
    Scratch::write($libraries, $library, 'a library');

    expect(TurboPlatform::linksMusl($libraries))->toBe($musl);
})->with([
    'musl' => ['ld-musl-x86_64.so.1', true],
    'glibc' => ['ld-linux-x86-64.so.2', false],
    'no loader' => ['libc.so.6', false],
]);
