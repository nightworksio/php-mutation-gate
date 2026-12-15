<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Config\PestChildren;
use NightWorksIO\MutationGate\Config\Setting;
use NightWorksIO\MutationGate\Tests\Support\Configs;

it('writes each call\'s key, and writes the config back with the same call', function (Closure $call, string $path, string $value, string $method): void {
    [$at, $php] = Configs::oneCall($call, $path);

    expect($at)->toBe($value)->and($php)->toContain(sprintf('%s(', $method));
})->with([
    'PestChildren::processesServed' => [static fn(): Setting => PestChildren::processesServed(), 'pest.childProcesses', 'serve', 'PestChildren::processesServed'],
    'PestChildren::processesOff' => [static fn(): Setting => PestChildren::processesOff(), 'pest.childProcesses', 'off', 'PestChildren::processesOff'],
    'PestChildren::coverageCounted' => [static fn(): Setting => PestChildren::coverageCounted(), 'pest.childCoverage', 'counted', 'PestChildren::coverageCounted'],
    'PestChildren::coverageOff' => [static fn(): Setting => PestChildren::coverageOff(), 'pest.childCoverage', 'off', 'PestChildren::coverageOff'],
]);
