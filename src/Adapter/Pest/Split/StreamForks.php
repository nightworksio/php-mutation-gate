<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest\Split;

use function array_diff_key;
use function array_key_exists;
use function sprintf;

/**
 * The children a split stream's results say it forked (ADR-0117), and how
 * each came out of its test, which a SIGKILL its parent saw after the
 * child's own line does not undo. Where no line says how, the mutant passed
 * the test where no child of it was forked there, and its child was lost
 * where one was: its stream stopped before anything wrote how it came out.
 *
 * @internal
 */
final class StreamForks
{
    /** @var array<string, string> each child forked, by its mutant and test: its test */
    private array $forked = [];

    /** @var array<string, ChildEnd> how each child came out of its test, by its mutant and test */
    private array $ends = [];

    /** Takes what a line says of a fork. */
    public function take(StreamRead $read): void
    {
        $child = sprintf('%s %s', $read->mutant, $read->test);
        $end = $read->childEnd();

        if ($read->kind === StreamLine::FORKED) {
            $this->forked[$child] = $read->test;
        }

        if ($end instanceof ChildEnd && ($end !== ChildEnd::Lost || ! array_key_exists($child, $this->ends))) {
            $this->ends[$child] = $end;
        }
    }

    /** How the child of this mutant came out of this test. */
    public function endOf(string $mutant, string $test): ChildEnd
    {
        $child = sprintf('%s %s', $mutant, $test);

        if (array_key_exists($child, $this->ends)) {
            return $this->ends[$child];
        }

        return array_key_exists($child, $this->forked) ? ChildEnd::Lost : ChildEnd::Passed;
    }

    /**
     * The test of each child forked that no line wrote how it came out of.
     *
     * @return array<string, string> by its mutant and test
     */
    public function unheardTests(): array
    {
        return array_diff_key($this->forked, $this->ends);
    }
}
