# ADR-0343: A second wave fits the pool and one matrix of jobs

**Status:** Accepted
**Date:** 2026-12-06
**Amends:** [0303](0303-a-job-runs-its-own-tail-where-its-wave-outnumbers-the-pool.md): §6, how many shares a second wave of jobs that run their own tail is cut into
**Amends:** [0190](0190-a-shard-hands-what-it-left-to-a-second-wave.md): what the cut does with a second wave one matrix of jobs cannot hold

## Context

ADR-0303 §6 cuts the shares of a second wave whose jobs run their own tail
to the job's limit, and never makes a share larger than that limit to fit
the pool: "it makes as many shares as the limit holds, run in waves". That
count has no bound. GitHub makes at most 256 jobs of one matrix, and refuses
the whole job where its strategy makes more. The refusal shows only on the
run's page; the `leftover` job is never created, and is not listed as
skipped.

Of the default branch's runs from 46964929812 to 47568468702 that cut a
second wave, all but one were refused so. Their `leftovers` jobs wrote
4,052, 789, 1,538, 736, 3,361, 1,175 and 1,372 shares. With no second wave, the verdict
counted every mutant the first wave left as not killed, and run 47568468702
scored 21.14%. The one run between them that cut fewer, 47216347958, ran 139
`leftover` jobs.

`LeftoverCut` already grows its capacities until the shares fit one matrix,
for shares whose jobs stop at their target. It left out shares whose jobs
run their own tail, and the fold of ADR-0303 §6 passed it the pool only to
leave it unused for them.

## Decision

1. **A second wave whose jobs run their own tail is cut into at most the
   pool's shares, and never more than one matrix of jobs holds.** The pool
   is `shards.max`, written or learned (ADR-0303 §2), bounded by 256. Where
   the shares cut to the job's limit come to more, every capacity grows, as
   it does for shares whose jobs stop at their target, until they fit or
   each shard holds one share.
2. **A share may hold more than its job's limit.** Its job still runs its
   own tail and stops at its limit. What it did not judge by then is handed
   on as ADR-0300 says, and the verdict counts it unfinished. The fold of
   ADR-0303 §6, from shares of jobs that stopped at their target, cuts the
   same way.
3. **A share never holds two shards' mutants**, as before. Where more shards
   left mutants than the pool holds, each keeps one share.
4. **The cut refuses a second wave that one matrix cannot hold.** Where the
   shares still come to more than 256, as only more than 256 shards that
   each left mutants can make them, `leftovers` fails, says how many jobs
   and shards, and writes no shares.

## Alternatives considered

| Alternative | Why not |
|---|---|
| **Keep "as many shares as the limit holds", bounded by 256 alone** | 256 jobs of a 45-minute limit queue in waves of the pool, 18 on the gate's own runs: over ten hours of wall time for one run, and every job starts its second pass again from nothing (ADR-0303's context). |
| **Split the second wave over several matrices** | Each matrix is a job of the workflow written in advance; the workflow cannot add matrices as a run needs them, and the waves would still queue on the pool. |
| **Let one job run several shares one after another** | ADR-0303 §6 rejects it: each share needs its shard's run, map and result, and a stop that leaves the later ones their time. |
| **Leave the matrix to fail** | The second wave then runs nothing, and the verdict counts every left mutant as not killed: the failure the context shows. |

## Consequences

- Every second wave GitHub is asked for is one it creates.
- A run whose first wave left more than the pool's jobs can judge counts
  the rest unfinished, where it counted all of them unfinished before.
- A second wave's wall time is at most about one job's limit where the pool
  runs its jobs at once.

## Related

- [ADR-0190](0190-a-shard-hands-what-it-left-to-a-second-wave.md): the second wave.
- [ADR-0195](0195-a-streamed-job-is-priced-at-its-wall-time.md): one matrix of jobs as the bound of a cut.
- [ADR-0300](0300-a-kill-left-unvouched-by-the-time-is-handed-on.md): what the time left unjudged is handed on.
- [ADR-0303](0303-a-job-runs-its-own-tail-where-its-wave-outnumbers-the-pool.md): the pool, and jobs that run their own tail.
