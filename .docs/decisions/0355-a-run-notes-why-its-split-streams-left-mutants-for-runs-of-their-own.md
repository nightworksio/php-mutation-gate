# ADR-0355: A run notes why its split streams left mutants for runs of their own

**Status:** Accepted
**Date:** 2026-12-13

## Context

Split streams judge a mutant in a child forked per covering test (ADR-0117).
A mutant they cannot judge goes to a run of its own: one Pest process for that
mutant alone. Five things leave a mutant there:

- the test that killed its child touched what a child shares with its parent
  (ADR-0349);
- its file loaded before its schema was served;
- a covering test did not pass in the parent, or no stream ran it;
- a covering test forked nothing;
- its child ended without writing how it came out, which includes a child past
  its parent's deadline for the test (ADR-0353).

In leftover 4.2 of run 49088606256 on main the streams left 199 of 322 mutants
for their own runs, which took 790 of the job's 1752 seconds. Nothing in the
run's records says which of the five left them, so which one to make cheaper
is unknown.

## Decision

1. When the streams leave a mutant for its own run, they keep the first cause
   its covering tests give, in the order above: shared state touched by its
   killing test, then an unserved file, then, test by test in covering order,
   a test that did not pass, forked nothing or lost its child.
2. Once every mutant has its result, the run writes one `own-runs` record per
   cause to its results, with the cause and how many mutants it left.
3. The gate reads those records, sums them by cause, and adds a note to the
   run's result: how many mutants the streams left, and how many for each
   cause. A note never blocks a verdict.

## Consequences

- Every shard's and leftover's result names what sent its mutants to runs of
  their own, so the next change to the streams can target the largest cause.
- Each mutant counts once, under one cause, though more than one may hold.
- A cause the gate does not know is still counted, under its own name.
