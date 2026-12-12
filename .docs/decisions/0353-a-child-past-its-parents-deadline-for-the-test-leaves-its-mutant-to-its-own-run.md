# ADR-0353: A child past its parent's deadline for the test leaves its mutant to its own run

**Status:** Accepted
**Date:** 2026-12-12
**Amends:** [0177](0177-a-child-times-out-only-against-its-parents-own-time.md): decision 1, for a child past the deadline its parent is held to

## Context

ADR-0177 holds a child to `timeouts.most` alone until its parent ends the
test, and lets it leave its place once it ran past the map's time. It
rejected stopping such a child and leaving its mutant to its own run,
because each hung mutant of a busy test would then pay a run of its own
instead of "a few seconds in its stream".

A parent ends a test only after it has forked a child for every mutant
the test reaches, waiting for a place for each. In a test whose sites
are the likely killers of many mutants, that takes minutes, and every
child that left its place runs on until then, or until `timeouts.most`.

Shard 6 of the gate's own push run on `main` (plan `ec81f42c`, 3,597
mutants in its first pass) did not end its first pass in 43 minutes, so
it wrote no results. Run locally on the same plan:

- every one of the 287 children that ran over 30 s ran while its parent
  had not yet ended its test;
- `RunCommandTest`, whose tests the map times at 1 to 3 s, had children
  running up to 121 s;
- 1,774 children took 27,049 s in 2.5 minutes, against 342 s for their
  parents' own runs of the same tests.

The children that left their places also ran beside those in places, so
the stream used more processes than its share of the cores, which slowed
every parent and raised each stream's slowdown from 1 to 8.5.

## Decision

1. **A child still running past the deadline its parent is held to for
   the test is stopped, and its mutant is left to its own run.** The
   deadline is the one `splitStream.parentDeadline` holds the parent to:
   `timeouts.perTest` times the map's time of the test, never under
   `timeouts.testFloor`, times the stream's slowdown, never past
   `timeouts.most`, counted from the child's fork.
2. **Its stream writes it as killed by something other than its test**,
   which leaves its mutant to a run of its own where no other child
   killed it or timed out. No timeout is decided against the map's time.
3. **Nothing else changes.** Where the parent has no deadline, where the
   map has no time for the test, where the stream counts steps (ADR-0147),
   or once the parent ended the test, the child is held as ADR-0177 holds
   it.

## Why no verdict loosens

- A cut child decides nothing. Its mutant is judged by another child that
  killed it or timed out, or by its own run, held to `timeouts.perTest`
  times its tests' own times as every own run is.
- The deadline already decides when the parent itself gives up on the test
  and its stream starts again slower. A child past it is past what the
  stream allows the unmutated test.

## Alternatives considered

| Option | Why not |
|---|---|
| Time the child out at the map's limit | Restores the false timeouts ADR-0177 removed: a slow machine turns survivors into kills. |
| Cut at a fixed multiple of the map's time | A multiple the stream did not measure is a guess; the slowdown is what the stream measured on this machine. |
| Fork a heavy test's mutants across more parts | Spreads the children, but each still runs until `timeouts.most`. |
| Keep ADR-0177 as it stands | A shard of the gate's own run spends its whole budget on children that decide nothing. |

## Consequences

- A mutant that hangs in a busy test costs at most its parent's deadline in
  its stream, then a run of its own.
- Fewer children run beside the places, so a stream stays nearer its share
  of the cores.
- A mutant that is only slow, and that the parent would have shown slow
  too, runs on its own instead of in its stream.

## Related

- [ADR-0117](0117-a-kill-judged-against-its-own-unmutated-stream-needs-no-control.md)
- [ADR-0147](0147-a-stream-records-its-own-lines-and-holds-a-child-to-its-parent-s-steps.md)
- [ADR-0177](0177-a-child-times-out-only-against-its-parents-own-time.md)
