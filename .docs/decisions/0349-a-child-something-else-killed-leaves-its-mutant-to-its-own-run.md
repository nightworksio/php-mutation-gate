# ADR-0349: A child something else killed leaves its mutant to its own run

**Status:** Accepted
**Date:** 2026-12-10
**Amends:** [0117](0117-a-kill-judged-against-its-own-unmutated-stream-needs-no-control.md): what a parent writes of a child SIGKILL ended, and what the verdicts read of it

## Context

A child a split stream forks for a mutant writes how its test went, then
ends itself by a signal: SIGUSR1 where the test failed, SIGKILL where it
passed. The parent wrote nothing for a child SIGKILL ended, as that child
had written its own line, and the verdicts read a test no line names for a
mutant as one its child passed.

SIGKILL is also how the kernel ends a process past its cgroup's memory, and
how any other process with the right to stop it does. A child ended that
way before it wrote its line looked to its parent like one that passed, so
its mutant could survive a test its child never finished.

In a Linux container, one Contract suite run of three let the mutant of
`Money.php:27` that turns `$amount--` into `$amount++`, a loop that never
ends, survive its split stream while its own run timed out. Traces of 36
further runs found no child SIGKILL ended without a line, so what ended
that child is unknown; a child ended with no line of its own is read the
way described above.

## Decision

1. **The parent writes a `sigkilled` line for each child SIGKILL ended,**
   as it reaps it. A child still ends itself by SIGKILL once it wrote that
   its test passed, and by SIGUSR1 once it wrote that it failed.
2. **A child's own line outranks the parent's.** The child writes before it
   ends and the parent writes after it reaped it, so where both name the
   same mutant and test, the child's line comes first and stands.
3. **A `sigkilled` line alone says the child was lost:** something other
   than its test killed it before it wrote anything, which says nothing of
   its mutant. A lost child decides nothing. Where no other child of the
   mutant killed it or overran, the mutant goes to its own run, as one whose
   covering test forked nothing does (ADR-0117).
4. A child the parent stopped past its limit still reads as timed out: the
   parent reaps it itself and writes `timeout`, never `sigkilled`.

## Alternatives considered

- **End a passing child by another signal, as SIGUSR2,** so a SIGKILL
  could only come from elsewhere. That saves the line per passing child,
  but changes what each child runs as it ends, which no coverage map the
  gate measures in one process sees: the gate's own pre-push could not
  judge the change.
- **Read a test no line names as undecided.** A covering test whose run
  never reaches the mutant's site forks no child and writes no line for it,
  rightly read as passed; sending each such mutant to its own run would undo
  what the streams save.

## Consequences

- A stream child killed for memory, or by anything outside the gate, costs
  its mutant an own run instead of a false survivor.
- Each passing child adds one line to its stream's results.
- Progress counts no lost child as a decided mutant.
