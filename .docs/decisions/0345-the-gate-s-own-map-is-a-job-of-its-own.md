# ADR-0345: The gate's own map is a job of its own

**Status:** Accepted
**Date:** 2026-12-07
**Amends:** [0152](0152-the-gate-s-own-map-joins-the-runner-contract-s-report.md): the job that makes the map, and what `mutation` and `replay` wait for

## Context

The gate's own CI makes its map in `coverage`: it runs Pest's highest
runner contract leg under coverage, joins the leg's PHP report with the
suite's, reads the joined report into the map and uploads it. The same job
then runs Pest's lowest leg and merges every report into the floor (G7).
`mutation` and `replay` wait for the whole job, so the lowest leg and the
merge, which the map does not read, stand between the map and every plan.
On a pull request they take about seven minutes of a run's wall time.

## Decision

1. **`map` makes the map.** It waits for `tests and coverage`, runs Pest's
   highest leg under `covered.sh`, joins the leg's report with the suite's
   (`process-coverage.php joined`), reads the joined report with
   `mutation-gate coverage --from` and uploads `mutation-gate-map`. It
   uploads the lines the leg ran as `coverage-of-runner`. `mutation` and
   `replay` wait for `map` and take the map where its step succeeded.
2. **`coverage` holds the floor.** It waits for `tests and coverage`, `map`
   and Outbreak's boundary, runs Pest's lowest leg under `covered.sh`, and
   merges the suite's lines, the highest leg's from `coverage-of-runner`,
   the lowest leg's and the boundary's into the floor (G7). `sonarcloud`
   reads the merged report and waits for `coverage` alone.
3. **The joined report is read in `map`, which holds no secret and no token
   that can write.** ADR-0006 reads a PHP map only in the job that wrote
   it; `map` runs the project's code already and hands on only the gate's
   own map and the leg's collected lines.

## Why no verdict moves

- **The map is joined from the same two reports.** The suite's and the
  highest leg's, by the same script.
- **The floor merges the same four reports.** The highest leg's lines
  arrive as an artifact instead of a directory of the same job.

## Alternatives considered

| Alternative | Why not |
|---|---|
| Run the lowest leg before the map in `coverage` | The map would wait for it as it does now. |
| Run the highest leg beside the suite, in a job of its own | The join still waits for the suite's report, so it saves the leg's minutes only where the leg outlasts the suite, and it adds a job's setup. |
| Let `mutation` wait for `tests and coverage` alone | Its plan would run the suite under coverage itself, without the runner contract's lines (ADR-0152). |

## Consequences

- `mutation` and `replay` start once `map` ends, before the lowest leg
  runs.
- A failing lowest leg or a red floor holds back neither the map nor the
  mutation verdict; it fails `coverage`, which reports it.
- A failing highest leg withholds the map, and `coverage` fails, having no
  leg's lines to merge.

## Related

- [ADR-0006](0006-shards-are-cut-by-learned-cost-and-planned-once.md)
- [ADR-0019](0019-contributor-automation-runs-no-pull-request-content-where-it-can-write.md)
- [ADR-0152](0152-the-gate-s-own-map-joins-the-runner-contract-s-report.md)
