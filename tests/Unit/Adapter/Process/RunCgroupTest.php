<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Process\RunCgroup;

it('reads a cgroup whose memory events count a process killed for memory as killed for memory, and no other', function (string $events, bool $killed): void {
    expect(RunCgroup::killedForMemory($events))->toBe($killed);
})->with([
    'one killed' => ["low 0\nhigh 0\nmax 12\noom 1\noom_kill 1\noom_group_kill 1\n", true],
    'many killed' => ["low 0\nhigh 0\nmax 40\noom 3\noom_kill 17\noom_group_kill 3\n", true],
    'at its limit, none killed' => ["low 0\nhigh 0\nmax 12\noom 1\noom_kill 0\noom_group_kill 0\n", false],
    'a group killed, its count read alone' => ["oom_group_kill 1\noom_kill 0\n", false],
    'unread' => ['', false],
]);
