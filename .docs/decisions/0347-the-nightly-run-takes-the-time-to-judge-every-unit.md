# ADR-0347: The nightly run takes the time to judge every unit

**Status:** Accepted
**Date:** 2026-12-08

## Context

The gate's own config held every shard's gate to `shards.jobLimit: 45m`, in
every context. A pull request's run judges what it reaches, so it fits. The
scheduled run of `ci` judges every unit (`unproven`), and does not: run
47824335917 on ed361e6d5 cut 28 shards, nine of them stopped at the limit,
the shards took 1,047 runner minutes, and the verdict could not judge, with
the project at 33.62%. A run that stops a unit leaves no proof of it and
does not pass, so `passed` (ADR-0141) stayed where it was, and every pull
request reached everything changed since.

Each proof's key also holds every file outside the test directories that no
map shows run (ADR-0007), so a commit that changed only a file no test reads,
such as `Dockerfile` or `typos.toml`, made every proof of main stale.

## Decision

1. **The 45 minutes are a pull request's.** `shards.jobLimit: 45m` moves into
   `contexts.pr`. A run on main stops at its job's limit, which the workflow
   hands the plan from `shard-timeout`.
2. **`ci` hands each event its own job limit.** Both mutation callers pass
   `shard-timeout`: 330 minutes on the nightly run, 60 on a push and 360,
   the workflow's default, on a pull request, where `shards.jobLimit` stops
   the gate first.
3. **Files no test reads leave the proof keys.** `proofs.ignore` names, beside
   `.docs/decisions/**`, the paths no PHP file under `src`, `plugins`, `tests`
   or `bin` names, and that no script hands a test: `.dockerignore`,
   `.github/ISSUE_TEMPLATE/**`, `.github/actionlint.yaml`,
   `.github/allowed_signers`, `.github/dependabot.yml`, `.github/herald/**`,
   `.github/pull_request_template.md`, `.github/spec-map.json`,
   `.markdownlint.jsonc`, `CODE_OF_CONDUCT.md`, `Dockerfile`, `box.json.dist`,
   `cliff.toml`, `lychee.toml`, `scoper.inc.php` and `typos.toml`.
   `.github/test-services.json` names no PHP file but `servers.py` hands its
   addresses to the tests, so it stays.

## Why no verdict moves

- **A pull request's run is unchanged.** It lays `contexts.pr`, so its
  shards stop where they did.
- **The ignored paths are read by nothing a mutant's tests run.** A change
  to one cannot change what a test judges, which is what `proofs.ignore`
  states (ADR-0007).

## Alternatives considered

| Alternative | Why not |
|---|---|
| Exempt every path a commit of the gate often changes (`.docs`, `.github/scripts`, `ARCHITECTURE.md`) | The Docs and Arch tests read them, so a proof under a key that left them out could stand for a test that now fails. |
| Give main's pushes the long limit too | A push to main holds the next one in its concurrency group; hours-long pushes would queue every merge behind them. |
| More shards at 45 minutes | The plan's estimate cut 28 shards it priced to fit; the units that stopped took longer than priced, and more shards pay more setup for the same work. |

## Consequences

- The nightly run can take up to five and a half hours of wall time, on Arm
  runners a public repository does not pay for.
- A nightly run that judges every unit without a survivor moves `passed`, and
  pull requests reach only what changed since.
- A push to main stops its gate at the hour its job holds, less setup and
  wind-down, rather than at 45 minutes.

## Related

- [ADR-0007](0007-a-proof-is-keyed-by-everything-its-verdict-reads.md)
- [ADR-0114](0114-a-shard-is-cut-to-fit-its-job-and-stops-before-it.md)
- [ADR-0141](0141-a-failed-run-on-the-default-branch-still-stands-for-the-units-it-fully-judged.md)
- [ADR-0196](0196-a-job-stops-at-its-target-less-what-it-measured.md)
- [ADR-0303](0303-a-job-runs-its-own-tail-where-its-wave-outnumbers-the-pool.md)
