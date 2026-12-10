<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\PhpStan\PhpIni;
use NightWorksIO\MutationGate\Core\Format\JsonText;
use NightWorksIO\MutationGate\Core\Format\Node;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Tests\Support\Scratch;

afterEach(function (): void {
    Scratch::sweep();
});

it('sets Xdebug\'s variable to the mode its settings name, over the one the environment has', function (): void {
    expect(PhpIni::of(Node::decode(JsonText::compact(['xdebug.mode' => 'off'])), NotGiven::value())->environment(['XDEBUG_MODE' => 'coverage', 'HOME' => '/home/ci']))
        ->toBe(['XDEBUG_MODE' => 'off', 'HOME' => '/home/ci']);
});

it('leaves the environment as it is where its settings name no mode', function (): void {
    expect(PhpIni::of(Node::decode(JsonText::compact(['pcov.enabled' => false])), NotGiven::value())->environment(['XDEBUG_MODE' => 'coverage']))
        ->toBe(['XDEBUG_MODE' => 'coverage'])
        ->and(PhpIni::none()->environment([]))->toBe([]);
});

it('passes each setting as a -d argument, spelling booleans and numbers as PHP does, and leaving what is no single value empty', function (): void {
    $written = ['pcov.enabled' => false, 'opcache.enable_cli' => true, 'xdebug.mode' => 'off', 'memory_limit' => 512, 'precision' => 14.5, 'a.list' => [1]];

    expect(PhpIni::of(Node::decode(JsonText::compact($written)), NotGiven::value())->arguments('/project', '/tmp/cache'))
        ->toBe(['-dpcov.enabled=0', '-dopcache.enable_cli=1', '-dxdebug.mode=off', '-dmemory_limit=512', '-dprecision=14.5', '-da.list=']);
});

it('names a file cache under the directory it is given, made, where its settings ask for a file cache alone and name none', function (array $written, string $expected, bool $made): void {
    $cache = sprintf('%s/opcache/cli', Scratch::directory());

    expect(implode(' ', PhpIni::of(Node::decode(JsonText::compact($written)), NotGiven::value())->arguments('/project', $cache)))
        ->toBe(sprintf($expected, $cache))
        ->and(is_dir($cache))->toBe($made);
})->with([
    'alone, naming none' => [['opcache.file_cache_only' => true], '-dopcache.file_cache_only=1 -dopcache.file_cache=%s', true],
    'alone, naming one' => [['opcache.file_cache_only' => true, 'opcache.file_cache' => '/kept'], '-dopcache.file_cache_only=1 -dopcache.file_cache=/kept', false],
    'not alone' => [['opcache.file_cache_only' => false], '-dopcache.file_cache_only=0', false],
]);

it('loads PHPStan\'s turbo build for its platform where the project ships one and the settings ask for it, and none for no platform', function (bool $turbo, string $platform, bool $shipped, bool $loaded): void {
    $root = Scratch::directory();
    $build = sprintf('%s/vendor/phpstan/phpstan/turbo-ext/%s/%s', $root, $platform, sprintf('phpstan_turbo-%d.%d%s.%s', PHP_MAJOR_VERSION, PHP_MINOR_VERSION, ZEND_THREAD_SAFE ? '-zts' : '', PHP_OS_FAMILY === 'Windows' ? 'dll' : 'so'));

    if ($shipped) {
        Scratch::write(dirname($build), basename($build), 'a turbo build');
    }

    expect(PhpIni::of(Node::decode(JsonText::compact(['memory_limit' => 512])), $turbo ? $platform : NotGiven::value())->arguments($root, '/tmp/cache'))
        ->toBe($loaded ? ['-dmemory_limit=512', sprintf('-dextension=%s', $build)] : ['-dmemory_limit=512'])
        ->and(PhpIni::none()->arguments($root, '/tmp/cache'))->toBe([]);
})->with([
    'asked, shipped' => [true, 'linux-gnu-x86_64', true, true],
    'asked, none shipped' => [true, 'linux-gnu-x86_64', false, false],
    'shipped, not asked' => [false, 'linux-gnu-x86_64', true, false],
    'asked, no platform, a build shipped where its directory would be' => [true, '', true, false],
])->skip(fn(): bool => extension_loaded('phpstan_turbo'), 'this PHP has PHPStan\'s turbo build loaded');

it('names the turbo build of a thread-safe PHP apart from the one of a PHP that is not', function (bool $threadSafe): void {
    $root = Scratch::directory();
    $directory = sprintf('%s/vendor/phpstan/phpstan/turbo-ext/macos-arm64', $root);
    $file = sprintf('phpstan_turbo-%d.%d%s.%s', PHP_MAJOR_VERSION, PHP_MINOR_VERSION, $threadSafe ? '-zts' : '', PHP_OS_FAMILY === 'Windows' ? 'dll' : 'so');
    Scratch::write($directory, $file, 'a turbo build');

    expect(PhpIni::build($root, 'macos-arm64', $threadSafe))->toBe(sprintf('%s/%s', $directory, $file))
        ->and(PhpIni::build($root, 'macos-arm64', ! $threadSafe))->toBe('');
})->with(['thread-safe' => [true], 'not thread-safe' => [false]]);
