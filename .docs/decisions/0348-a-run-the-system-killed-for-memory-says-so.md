# ADR-0348: A run the system killed for memory says so

**Status:** Accepted
**Date:** 2026-12-10
**Amends:** [0158](0158-the-gate-holds-every-process-it-starts-in-a-session-and-a-cgroup.md): decision 4, how a run past its memory ends
**Amends:** [0330](0330-a-crashed-run-leaves-what-it-had-not-killed-to-a-later-wave-and-voids-no-other.md): decision 1, a kill for memory is a crash whatever its opening run said

## Context

A contained run that goes past `processes.memory` is killed whole by the
kernel, since its cgroup sets `memory.oom.group` (ADR-0158). The run then
ends as one a SIGKILL ended, exit code 137, and decision 4 has it end as it
would where PHP's `memory_limit` ended it. The gate told it by nothing else.

The scheduled run 48344389577 on c1c6563c0 could not judge shard 18. Its
Pest run had passed its opening test and made 23097 mutants, and its log
showed the machine's free memory falling to 4.8 GB of 16.7 GB and swap in
use before Pest ended with 137 after 50 minutes. The verdict said: "Pest's
opening run failed no test, yet ended with exit code 137, so Pest made no
mutant. PHPUnit fails such a run on a warning, deprecation or notice where
phpunit.xml says to." That is the opening run's explanation (ADR-0330
decision 1), read where the run wrote no records and Pest printed only its
opening test. Whether the kernel killed it for memory, nothing recorded.

The cgroup records it: `memory.events` counts each process the kernel
killed for memory under `oom_kill`, and the gate reads its cgroup's files
until it removes it.

## Decision

1. **The gate reads a run's `memory.events` as the run ends,** before it
   kills and removes the run's cgroup. A run that did not succeed, and whose
   cgroup counts a process killed for memory, ends **killed for memory**,
   whatever its exit code. One that exited 0 succeeded: a child the kernel
   killed is the run's own to tell of.
2. **Its message says so**: "The system killed Pest's mutation run for
   memory (ended by signal 9, exit code 137), so the run did not finish: its
   processes together held more than processes.memory lets the runs the gate
   starts hold", with what Pest said.
3. **A run killed for memory is a crash** (ADR-0330) where Pest had written
   every mutant it made, so what it had not killed goes to a later wave, and
   it is never read as its opening run's issues: where it wrote no records,
   it cannot be judged, with the message above.
4. An uncontained run, or one on a system with no cgroup v2, has no
   `memory.events` and ends as before.

## Alternatives considered

- **Read the kill from the kernel's log.** `dmesg` needs privileges a
  hosted runner's job does not hold, and names a process, not a run.
- **Take 137 as memory.** A deadline's stop, a watchdog's and a process's
  own `kill -9` end the same way; the cgroup's count tells them apart.

## Consequences

- A shard that outgrows its memory says so, so the next step is in reach:
  fewer processes, a smaller share of the suite, or the leak itself.
- A run killed for memory after it wrote every mutant hands the rest on
  instead of failing its shard.
