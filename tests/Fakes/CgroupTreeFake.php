<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Tests\Fakes;

use function array_key_exists;
use function array_keys;
use function in_array;

use NightWorksIO\MutationGate\Adapter\Process\CgroupKnob;

use function sprintf;
use function str_starts_with;
use function stream_get_wrappers;
use function stream_wrapper_register;
use function stream_wrapper_unregister;
use function strlen;
use function substr;

/**
 * A cgroup tree held in this process, served as `cgroup://`: a directory
 * made in it holds a file of each knob at once, as Linux's does, and the
 * knobs read and write as files.
 */
final class CgroupTreeFake
{
    public const string ROOT = 'cgroup://gate';

    private const string PROTOCOL = 'cgroup';

    private const string DIRECTORY = "\0directory";

    private const int DIRECTORY_MODE = 0o40755;

    private const int FILE_MODE = 0o100644;

    /** PHP's stream context for the call, which PHP sets on every wrapper it makes. */
    public mixed $context = null;

    /** @var array<string, string> each file's contents, and each directory as such, by its path */
    private static array $tree = [];

    private string $path = '';

    private int $at = 0;

    /** The tree served, holding its root alone. */
    public static function served(): void
    {
        self::$tree = [self::ROOT => self::DIRECTORY];

        if (! in_array(self::PROTOCOL, stream_get_wrappers(), strict: true)) {
            stream_wrapper_register(self::PROTOCOL, self::class);
        }
    }

    /** The tree no longer served. */
    public static function unserved(): void
    {
        self::$tree = [];
        stream_wrapper_unregister(self::PROTOCOL);
    }

    public function mkdir(string $path): bool
    {
        if (array_key_exists($path, self::$tree)) {
            return false;
        }

        self::$tree[$path] = self::DIRECTORY;

        foreach (CgroupKnob::cases() as $knob) {
            self::$tree[$knob->of($path)] = '';
        }

        return true;
    }

    public function rmdir(string $path): bool
    {
        foreach (array_keys(self::$tree) as $held) {
            if ($held === $path || str_starts_with($held, sprintf('%s/', $path))) {
                unset(self::$tree[$held]);
            }
        }

        return true;
    }

    /** @return array<string, int>|false */
    public function url_stat(string $path): array|false
    {
        return array_key_exists($path, self::$tree)
            ? ['mode' => self::$tree[$path] === self::DIRECTORY ? self::DIRECTORY_MODE : self::FILE_MODE, 'size' => strlen(self::$tree[$path])]
            : false;
    }

    public function stream_open(string $path, string $mode): bool
    {
        $this->path = $path;
        $this->at = 0;

        if (str_starts_with($mode, 'w')) {
            self::$tree[$path] = '';
        }

        return array_key_exists($path, self::$tree) && self::$tree[$path] !== self::DIRECTORY;
    }

    public function stream_read(int $count): string
    {
        $read = substr(self::$tree[$this->path], $this->at, $count);
        $this->at += strlen($read);

        return $read;
    }

    public function stream_write(string $data): int
    {
        self::$tree[$this->path] = sprintf('%s%s', self::$tree[$this->path], $data);

        return strlen($data);
    }

    public function stream_flush(): bool
    {
        return true;
    }

    public function stream_eof(): bool
    {
        return $this->at >= strlen(self::$tree[$this->path]);
    }

    /** @return array<string, int> */
    public function stream_stat(): array
    {
        return ['mode' => self::FILE_MODE, 'size' => strlen(self::$tree[$this->path])];
    }
}
