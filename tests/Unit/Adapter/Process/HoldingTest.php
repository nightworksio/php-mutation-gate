<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Process\CgroupKnob;
use NightWorksIO\MutationGate\Adapter\Process\Cgroups;
use NightWorksIO\MutationGate\Adapter\Process\Holding;
use NightWorksIO\MutationGate\Tests\Fakes\CgroupTreeFake;

afterEach(function (): void {
    putenv(Cgroups::VARIABLE);
    CgroupTreeFake::unserved();
});

it('says the system killed a process of its cgroup for memory where the cgroup counts one, and never where it has no cgroup', function (string $events, bool $killed): void {
    CgroupTreeFake::served();
    putenv(sprintf('%s=%s', Cgroups::VARIABLE, CgroupTreeFake::ROOT));
    $held = Holding::told();
    file_put_contents(CgroupKnob::MemoryEvents->of(sprintf('%s/started-0', CgroupTreeFake::ROOT)), $events);
    putenv(Cgroups::VARIABLE);

    expect($held->outOfMemory())->toBe($killed)
        ->and(Holding::told()->outOfMemory())->toBeFalse();
})->with([
    'one killed' => ["oom 1\noom_kill 1\n", true],
    'none killed' => ["oom 0\noom_kill 0\n", false],
]);
