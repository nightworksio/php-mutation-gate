<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Mutator\Engine\Schema\SwitchCall;

it('switches a site by its id, and takes no values until it is told a call that does', function (): void {
    $switch = SwitchCall::of('on(%d)');
    $valuing = $switch->valuing('value(%1$d, %2$s, %3$s)');

    expect([$switch->on(4), $switch->values(), $valuing->values(), $valuing->on(4), $valuing->valued(4, '$a + 1', '$a - 1')])
        ->toBe(['on(4)', false, true, 'on(4)', 'value(4, $a + 1, $a - 1)']);
});

it('puts a valued call behind its guard, the original where the guard is false, unless the original holds another site', function (): void {
    $guarded = SwitchCall::of('on(%d)')->valuing('value(%1$d, %2$s, %3$s)')->guarded('live(%d)');
    $nested = '(live(7) ? value(7, $b, $c) : ($b)) + 1';
    $printing = 'sprintf("%d)", $a)';

    expect($guarded->valued(4, '$a + 1', '$a - 1'))->toBe('(live(4) ? value(4, $a + 1, $a - 1) : ($a + 1))')
        ->and($guarded->valued(4, $nested, '$a - 1'))->toBe(sprintf('value(4, %s, $a - 1)', $nested))
        ->and($guarded->valued(4, $printing, '$a'))->toBe(sprintf('(live(4) ? value(4, %1$s, $a) : (%1$s))', $printing));
});
