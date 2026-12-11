# ADR-0351: A stop under processes.contain freezes what its cgroup holds before it kills

**Status:** Accepted
**Date:** 2026-12-10
**Amends:** [0312](0312-processes-are-listed-from-proc-a-stop-sends-its-signals-itself-and-lists-at-most-32-times.md): decision 2, the order of a stop under `processes.contain`

## Context

A process held in a cgroup of its own (ADR-0158) is stopped by killing every
process its `cgroup.procs` holds, the process last, then its session, and
then the cgroup whole (ADR-0312 decision 2). The kills go out one at a time.
Between the kill of a child and the kill of its parent, the parent runs: a
shell wakes on its child's death and writes `Killed` to the output the gate
reads.

`RunCgroupTest`'s "stops, with a process at its deadline, every process in
its cgroup" failed so in run 48602518223 (PR #680): a `sh -c` whose `sleep`
was killed first ended with the output `Killed\n` where the test expected
none. A stop outside a cgroup does not race so: it freezes each process it
lists before it kills any (ADR-0312 decision 3).

## Decision

1. **A stop under `processes.contain` freezes every process its cgroup
   holds before it kills one**: the process first, then each other process
   `cgroup.procs` names, each by SIGSTOP. A pending SIGSTOP is acted on
   before its process next runs its own code, so a parent frozen before its
   child is killed never sees the child die.
2. **The kills follow as before**: every other process, the process last,
   then its session where it leads one, and then the cgroup whole and
   removed. A process forked between the read of `cgroup.procs` and its
   parent's freeze is killed with the cgroup.
3. A spared process (ADR-0310) is neither frozen nor killed, and nothing is
   stopped where the process itself is spared, as before.

## Alternatives considered

- **`cgroup.kill` alone, without the kills by id.** The kernel kills the
  cgroup's processes in one pass, but ADR-0310 has every signal the gate
  sends go through `SparedProcesses`, and the kills by id are what that
  rule reads.
- **`cgroup.freeze` before the kills.** It freezes the whole cgroup at once,
  but the freeze completes asynchronously: the gate would wait on
  `cgroup.events` for `frozen 1`, a wait a process in uninterruptible sleep
  can hold up. A SIGSTOP needs no wait: the kernel acts on it before the
  process runs its own code again.

## Consequences

- A stopped run's output holds what its processes wrote before the stop,
  and nothing a process wrote because another was killed.
- A stop under `processes.contain` sends twice as many signals: one
  SIGSTOP and one SIGKILL to each process the cgroup holds.
