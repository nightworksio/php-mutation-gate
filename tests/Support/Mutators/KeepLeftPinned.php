<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Tests\Support\Mutators;

use NightWorksIO\MutationGate\Core\Mutant\MutatorFamily;
use NightWorksIO\MutationGate\Core\Mutant\SourcePin;
use NightWorksIO\MutationGate\Mutator\FamilyHint;
use NightWorksIO\MutationGate\Mutator\Mutator;
use NightWorksIO\MutationGate\Mutator\MutatorName;
use NightWorksIO\MutationGate\Mutator\NodeClasses;
use NightWorksIO\MutationGate\Mutator\PinnedBySource;
use NightWorksIO\MutationGate\Mutator\Tags;
use NightWorksIO\MutationGate\Mutator\Unchanged;
use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\Plus;

/** Keeps the left side of a `+`, and is pinned by source: a test that reads the file must find a call to `array_sum` there. */
final readonly class KeepLeftPinned implements Mutator, PinnedBySource
{
    public function name(): MutatorName
    {
        return MutatorName::of('acme', 'KeepLeftPinned');
    }

    public function family(): MutatorFamily
    {
        return MutatorFamily::Arithmetic;
    }

    public function tags(): Tags
    {
        return Tags::none();
    }

    public function handles(): NodeClasses
    {
        return NodeClasses::of(Plus::class);
    }

    public function mutate(Node $node): Node|Unchanged
    {
        return $node instanceof Plus ? $node->left : Unchanged::node();
    }

    public function pin(): SourcePin
    {
        return SourcePin::call('array_sum');
    }

    public function hint(): FamilyHint
    {
        return FamilyHint::ofItsFamily();
    }
}
