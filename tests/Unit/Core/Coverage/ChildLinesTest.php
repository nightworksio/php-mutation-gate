<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Core\Coverage\ChildLines;

it('adds each listed test to the executable lines its processes ran, in the report\'s order, once each', function (): void {
    $children = ChildLines::none()
        ->ran('B', '/p/F.php', 3, 4, 3)
        ->ran('B', '/p/F.php', 3)
        ->ran('A', '/p/F.php', 3, 9)
        ->ran('A', '/p/G.php', 1)
        ->ran('C', '/p/F.php', 4);

    expect($children->onto([5 => 'A', 2 => 'B'], ['/p/F.php' => [3 => [2], 4 => [], 7 => [5]]]))
        ->toBe(['/p/F.php' => [3 => [5, 2], 4 => [2], 7 => [5]]])
        ->and(ChildLines::none()->onto([0 => 'A'], ['/p/F.php' => [3 => []]]))->toBe(['/p/F.php' => [3 => []]]);
});
