# ADR-0356: A plan prices a shard at its cost and learns only whole units

**Status:** Accepted
**Date:** 2026-12-14
**Amends:** [0195](0195-a-streamed-job-is-priced-at-its-wall-time.md): §4, the wall time a test-part shard is cut to fit
**Amends:** [0302](0302-a-plan-expects-a-streamed-shard-at-its-wall-time.md): what the plan expects a test-part shard's job to take

## Context

ADR-0195 §4 cuts a run that splits its test files into parts by each
shard's wall time, taken as its cost spread over the plan job's processes.
ADR-0302 has the plan expect each job at that same wall. Both read a
shard's cost as seconds of one process.

It is not. Every basis of a unit's cost is already a job's wall time:

- A learned cost is a share of the wall time a finished shard spent,
  start to end, on all its processes together (ADR-0341, ADR-0354).
- A measured cost is the first run's expected time spread over the
  runner's processes (ADR-0006).

Spreading it over the processes again prices each test-part job at a
quarter of its time on four processes.

Nightly run 49138678774 on main (fb1217fd0) shows it:

- Its 20 shards' costs came to 22.4 h, every second learned. The plan
  printed "about 41m of wall time and 5h 56m of runner time": the cost
  over 4 processes, plus about a minute of setup a shard.
- Shard 14 cost 524 s and was printed at about 3 minutes. It spent
  3,456 s.
- Together the shards spent 44.2 h, 7.5 times the runner time the plan
  printed.

The costs themselves were half the time spent. Of the 3,143 timings the
plan read, 1,060 (14.9 h) were taught by run 49046731082 on 5ae7a00ab,
before ADR-0354:

- That run stopped each shard at 3,600 s, with up to 5,437 mutants left
  unjudged.
- The units it judged in part learned only the part it judged.
- Its shard results give 15.2 h for those units. ADR-0354's scaling would
  have given 21.0 h. The nightly spent 31.5 h on them.

Every timing in that ledger predates ADR-0354. Smoothing did not cause
the low values: a new measurement weighs 0.9. The low value was the
newest one.

## Decision

The user chose this on 2026-12-14, over storing learned times as one
process's seconds. That option would have left first-run-measured
test-part shards at a quarter of their time and priced every whole shard
at four times its own.

1. **A shard's cost is its job's wall time.** The plan expects a shard,
   whole or one part of the test files, at its cost, its opening run and
   its setup. A run that cuts its test files into parts fits its shards to
   the target at their cost. A pulling job fits an item by its cost, and
   a verdict's cost account reads the plan the same way.
2. **Covering-test seconds are still spread over the processes.** A
   second wave's first pass, second pass and runs of mutants alone are
   priced from their covering tests' seconds. Those are one process's
   seconds, so they are still shared by the job's processes and the
   second pass is still scaled by its factor (ADR-0195 §1, §2).
3. **A ledger keeps only the timings of whole units.** Each timing a
   ledger writes says `"wholeUnit": true`: the gate learns a unit the budget
   left mutants of as the whole unit would take (ADR-0354). A timing
   without it, which every ledger written before this decision holds, is
   dropped when the ledger is read. The next plan prices those units by
   its first run, and the next full run learns them again.

## Why no verdict moves

A price decides only how many shards a run makes, what the plan expects
of them, and which items a pulling job takes. Every mutant is judged by
the same tests as before. A dropped timing changes only what the next
plan expects, never a proof.

## Alternatives considered

- **Store learned times as one process's seconds and drop the unmarked
  ones**: the option the user first chose. It fixes learned test-part
  shards only. It needs the first run multiplied back and whole shards
  divided, a second unit for one cost model.
- **Keep the timings held and let the next full run replace them**: a
  new measurement weighs 0.9, so one full run nearly replaces them. But
  that run would itself be planned from the budget-cut values, and it
  needs no marker. The user chose to drop them.
- **Drop the timings measured before a date or a commit**: a release
  before ADR-0354 run after the date would still be kept, and a ledger
  names no commit's ancestry. Only a mark the timing carries proves how
  it was learned.

## Consequences

- On the nightly's costs the plan would have printed about 22.4 h of
  runner time plus setup, in place of 5h 56m. A run's shard count grows
  to fit its target at that wall, as far as one matrix of jobs and the
  pool allow.
- The first plan after this merges reads no learned timing. It prices
  every unit by its first run, or by `costs.secondsPerLine` where the
  first run measured none.
- Two gaps stay open:
  - Each part of the test files takes about 74 minutes whatever its
    covering tests' seconds. Over the nightly's 17 shards that the tail
    did not stop, spent ≈ 4,435 s + 0.57 × cost.
  - A unit that holds a shard until the tail, such as `PhpFile.php` at
    15,638 s in shard 9, learns the tail as its cost.

## Related

- [ADR-0006](0006-shards-are-cut-by-learned-cost-and-planned-once.md): shards are cut by learned cost.
- [ADR-0305](0305-a-test-part-is-priced-by-its-own-tests.md): a test part is priced by its own tests.
- [ADR-0341](0341-a-shard-teaches-a-cost-only-for-the-mutants-it-ran.md): a shard teaches a cost only for the mutants it ran.
- [ADR-0354](0354-a-unit-the-budget-left-mutants-of-learns-what-the-whole-unit-would-take.md): a unit the budget left mutants of learns the whole unit.
- [ADR-0357](0357-the-opening-run-is-priced-at-its-wall-time.md): the opening run is priced at its wall time, under the same decision.
