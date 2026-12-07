# ADR-0346: Pest's highest leg runs beside the suite

**Status:** Accepted
**Date:** 2026-12-07
**Amends:** [0345](0345-the-gate-s-own-map-is-a-job-of-its-own.md): where the highest leg runs, and what `map` and `coverage` wait for

## Context

`map` waits for `tests and coverage`, then runs Pest's highest runner
contract leg under coverage, then joins the leg's report with the suite's.
The leg reads nothing the suite writes: it installs the runner contract's
fixture and runs the Contract suite on it. On the run that made `map` a job
of its own, the suite took 461 seconds, the leg 306 and the join 63, one
after the other, before any plan could start.

## Decision

1. **`leg` runs Pest's highest leg.** It waits for `what changed` alone,
   runs the leg under `covered.sh` while the suite runs, and uploads the
   leg's PHP report and the lines it ran together as `coverage-of-runner`. It leaves the leg's log as its evidence.
2. **`map` joins.** It waits for `tests and coverage` and `leg`, joins
   `report-of-tests` with the leg's report (`process-coverage.php
   joined`), reads the joined report with `mutation-gate coverage --from`
   and uploads the map. It runs no tests, so it leaves no evidence of its
   own.
3. **`coverage` waits for `leg`, not `map`.** The floor merges the leg's
   lines, which `leg` hands on; it reads nothing of the map.
4. **The leg's report is read in `map`, as the suite's is.** Neither job
   holds a secret or a token that can write (ADR-0006, ADR-0152).

## Why no verdict moves

- **The map is joined from the same two reports.** The leg runs the same
  script with the same fixture and settings; only the job it runs in moves.
- **The floor merges the same four reports.**

## Alternatives considered

| Alternative | Why not |
|---|---|
| Run the leg in `tests and coverage`, beside the suite | Both run under coverage on the same runner's cores, so each slows the other, and the job's failure would no longer say which suite failed. |
| Run the leg in the runner contract's Pest job, which runs it without coverage | That job runs only where a change reaches a runner, and the map needs the leg on every run that plans. |

## Consequences

- The leg's minutes leave the path to every plan: `map` starts once the
  suite ends and takes as long as the join.
- A run that judges mutants pays for one more job's setup, about half a
  minute of runner time.
- A failing leg fails `leg` and withholds the map; `coverage` fails, having
  no leg's lines to merge.

## Related

- [ADR-0006](0006-shards-are-cut-by-learned-cost-and-planned-once.md)
- [ADR-0152](0152-the-gate-s-own-map-joins-the-runner-contract-s-report.md)
- [ADR-0345](0345-the-gate-s-own-map-is-a-job-of-its-own.md)
