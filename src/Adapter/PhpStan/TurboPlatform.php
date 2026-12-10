<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\PhpStan;

use function in_array;
use function is_file;
use function mb_strtolower;

use NightWorksIO\MutationGate\Core\Local\System;
use NightWorksIO\MutationGate\Core\NotGiven;

use function php_uname;
use function sprintf;

/**
 * The name PHPStan gives a platform among the builds of its turbo
 * extension: by its machine, its OS family and, on Linux, its C library.
 *
 * @internal
 */
final readonly class TurboPlatform
{
    /** The platforms PHPStan ships a build for. */
    private const array BUILT = [
        'linux-gnu-x86_64',
        'linux-gnu-arm64',
        'linux-musl-x86_64',
        'linux-musl-arm64',
        'macos-arm64',
        'windows-x86_64',
    ];

    /** This machine's; none where PHPStan ships no build for it. */
    public static function here(): string
    {
        $uname = php_uname('m');

        return self::named($uname, System::here(), self::linksMusl('/lib', $uname));
    }

    /** This machine's where its build is asked for; not given where it is not. */
    public static function asked(bool $asked): string|NotGiven
    {
        return $asked ? self::here() : NotGiven::value();
    }

    /**
     * A platform's, by its machine as `uname -m` names it, its OS family
     * and whether it links against musl; none where PHPStan ships no build
     * for it.
     */
    public static function named(string $uname, System $system, bool $musl): string
    {
        $machine = self::machine($uname);
        $platform = match ($system) {
            System::Darwin => sprintf('macos-%s', $machine),
            System::Windows => sprintf('windows-%s', $machine),
            System::Linux => sprintf('linux-%s-%s', $musl ? 'musl' : 'gnu', $machine),
            System::Other => '',
        };

        return in_array($platform, self::BUILT, strict: true) ? $platform : '';
    }

    /**
     * Whether a Linux whose loaders lie in this directory links against musl,
     * as Alpine's does: it holds musl's loader for its machine, as `uname -m`
     * names it.
     */
    public static function linksMusl(string $libraries, string $uname): bool
    {
        return is_file(sprintf('%s/ld-musl-%s.so.1', $libraries, $uname));
    }

    /**
     * A machine as PHPStan names it among its builds, by `uname -m`'s name
     * for it; that name, lowercased, for any other.
     */
    private static function machine(string $uname): string
    {
        $machine = mb_strtolower($uname);

        return match ($machine) {
            'amd64' => 'x86_64',
            'aarch64' => 'arm64',
            default => $machine,
        };
    }
}
