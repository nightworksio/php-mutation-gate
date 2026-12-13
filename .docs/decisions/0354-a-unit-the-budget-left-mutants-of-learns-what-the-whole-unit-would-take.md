# ADR-0354: A unit the budget left mutants of learns what the whole unit would take

**Status:** Accepted
**Date:** 2026-12-13
**Amends:** [0341](0341-a-shard-teaches-a-cost-only-for-the-mutants-it-ran.md): what a shard its budget stopped teaches of a unit it judged in part

## Context

A finished shard shares the time it spent mutating among the units whose
mutants it ran, weighted by those mutants' durations (ADR-0341). A shard its
budget stops judges some of a unit's mutants and leaves the rest `unjudged`,
so the time it spent on the unit is the time of only part of it, and the unit
learns that time as its cost.

In run 49046731082 on main the plan priced its 20 shards at 4 to 29 minutes,
99% of it learned. Every shard ran 37 to 57 minutes. Shard 6, priced at
9 minutes, ran to its deadline at 56 minutes and left 694 mutants unjudged.
The units each shard judged in part learn only the part it judged, so the next
plan prices them as low again, and the shards its budget stops keep stopping.

## Decision

1. A unit's share of a shard's time is scaled by how many mutants the unit
   holds that ran or that the budget left, over how many ran. A mutant the
   budget left is one whose reason says what the time budget ran out before.
2. A unit the budget left no mutants of learns its share as before.
3. A unit none of whose mutants ran still learns nothing (ADR-0341).

## Consequences

- A shard its budget stops teaches each unit it judged in part a cost for the
  whole unit, so the next plan cuts that unit's work into more shards.
- The timings a shard teaches may add up to more than the time it spent: the
  scaled shares estimate work that did not run.
- A mutant left for another reason, such as one its run proved it cannot
  judge, does not scale the unit: its work is not the budget's to estimate.
