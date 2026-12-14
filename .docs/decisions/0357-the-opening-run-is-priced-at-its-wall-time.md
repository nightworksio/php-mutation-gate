# ADR-0357: The opening run is priced at its wall time

**Status:** Accepted
**Date:** 2026-12-14
**Amends:** [0008](0008-a-run-spends-its-time-on-the-riskiest-code-first.md): what a batch counts for the runner's opening run; [0013](0013-a-run-learns-which-tests-kill-and-how-wide-to-cut.md): what a shard's overhead counts for its opening run

## Context

Before a runner has measured an opening run of its own, the gate prices it at
the coverage map's timed tests added up, one after the other: the time the
suite takes in one process. The runner runs that opening run on as many
processes as the job runs at once, so the job waits for it a fraction of
that. Every other cost a plan reads, learned or measured, is already the
seconds a job waits.

The pre-push gate on a branch whose changed Plan tests reach 442 files showed
what that costs. The map's tests added up to 1,717.4 s. A shard's stop was
460 s: a ten-minute target less one minute of setup, 35 s of wind-down and a
45 s margin. A batch counts the opening run before its first unit, so 1,717.4 s
left no room for any unit. The batch was empty, the shard ran for 0.56 s, and
all nine changed units came back unjudged as if the budget had run out. On
the job's 8 processes the opening run takes about 1,717.4 / 8 = 215 s, which
leaves room for them.

## Decision

1. The opening run is priced at the map's timed tests added up, divided by the
   processes a job runs at once. A running shard divides by its pool's
   processes, and a plan by its own machine's, since the plan takes shard
   runners to be like it, as the first-run measurement does (ADR-0006).
2. This applies to the batches of a running shard and to the plan's cut: the
   opening run in a shard's overhead, and each shard's share of it in its
   estimate (ADR-0340).
3. The one-process total stays where a report states the suite's own time.

This applies the user's decision of 2026-12-14: every cost a plan reads is
the time a job waits for it. It needed no new decision.

## Consequences

- A shard whose map times a long suite starts units it used to refuse, and a
  plan expects each shard's opening run at the time its job waits for it.
- The plan cuts shards against a smaller overhead, so where the opening run
  was most of a shard's overhead it may cut more shards.
- A runner's measured opening run, once the ledger holds one, is unchanged:
  it was always a job's wall time.

## Related

- [ADR-0006](0006-shards-are-cut-by-learned-cost-and-planned-once.md): the first run, measured over the processes a runner runs at once
- [ADR-0340](0340-the-shards-of-a-test-file-cut-share-its-opening-run.md): the shards of a test-file cut share the opening run
