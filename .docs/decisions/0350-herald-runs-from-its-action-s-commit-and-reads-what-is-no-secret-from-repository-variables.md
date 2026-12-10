# ADR-0350: herald runs from its Action's commit and reads what is no secret from repository variables

**Status:** Accepted
**Date:** 2026-12-10
**Amends:** [0342](0342-herald-announces-the-repository-and-runs-its-merge-queue-as-an-app-of-its-own.md): how herald is pinned and runs its merge queue, where its channel and client ids are set, and what a job says until it is set up

## Context

[ADR-0342](0342-herald-announces-the-repository-and-runs-its-merge-queue-as-an-app-of-its-own.md)
pins herald three times over: the Action's commit, the release the Action
is told to run, and the digest of the image the merge queue runs. Dependabot
moves only the commit, so herald is left out of its updates and moves by
hand. The channel ids and the OAuth and App client ids stand in the configs
as placeholders, so setting herald up takes a pull request beside the
secrets.

herald 0.2 changes each of these:

- Its Action, called at the commit of a release's tag, runs that release's
  binary, checked against the release's `SHA256SUMS` and its attested
  provenance.
- The Action runs `merge-queue`, with `apply` for its steps.
- A config value that is no secret may be written `{ env = "NAME" }`. Where
  the variable is not set, the value is still to fill: `herald doctor` names
  the variable, and a run leaves out what holds it, or stops before anything
  posts where the config as a whole holds it.
- `herald merge-queue` reads the store, the queue's source and its write
  credential alone, and no destination's or marker's secret.

## Decision

1. **The pin.** Each use of herald's Action names the commit of a herald
   release, with its version as a comment, and gives no `release`. The
   Action runs the release whose tag is on that commit. Dependabot moves the
   commit with the other actions.

2. **The merge queue.** `herald-merge.yml` runs the Action's `merge-queue`
   command on the queue `main-queue` with `apply`. The job holds
   `HERALD_QUEUE_STORE_KEY` and `HERALD_MERGE_APP_KEY` alone of the
   environment's secrets.

3. **What is no secret.** The configs read each value the maintainer sets
   that is no secret from a repository variable, written `{ env = "NAME" }`,
   and each job hands on those its config reads:

   | Variable | What it holds | Read by |
   |----------|---------------|---------|
   | `HERALD_ANNOUNCE_CHANNEL_ID` | the Discord announce channel's id | `herald.toml` |
   | `HERALD_BUILD_CHANNEL_ID` | the Discord build channel's id | `herald.toml` |
   | `HERALD_MAINTAINERS_CHANNEL_ID` | the private maintainers' channel's id | both configs |
   | `HERALD_GOOGLE_CLIENT_ID` | the Google OAuth client's id the mail's refresh token was granted to | `herald.toml` |
   | `HERALD_MERGE_APP_CLIENT_ID` | the merge App's client id | `queue.toml` |

4. **Until it is set up.** Each job first runs
   `.github/actions/herald-ready`, which names each secret the environment
   `herald` lacks and each repository variable not set, as a notice and in
   the job's summary. Where any is missing, the job runs `herald doctor` on
   its config through the same Action, which fetches and verifies the
   release's binary and loads the config, and succeeds.

5. **A poll's time.** Each config's `[run] deadline` is 10 minutes, so a
   poll, its announcements and housekeeping end within the job's 15.

## Alternatives considered

| Option | Why it lost |
|--------|-------------|
| **The Action's `release` input and the image's digest beside the commit** | Three copies of one release, of which Dependabot moves one, so herald moves by hand. |
| **Placeholders in the configs, filled by a pull request** | Setting herald up would change a file as well as the repository's settings, and a config holding a placeholder its job needs stops that job. |
| **Variables of the environment `herald`** | The values are no secret; the environment is where the secrets are. |
| **Image versions read through the registry, with `packages_through = "registry"`** | No image is published yet, and ghcr.io refuses an anonymous pull of an image that does not exist as it does one that is private; herald fails the run at once on that refusal, every hour until the first release. The packages API and the classic token holding `read:packages` stay. |
| **A job that skips while it is not set up, as before** | It would say what is missing, but prove nothing of the Action, the release's binary or the config until the first real run. |

## Consequences

- Setting herald up takes the environment's secrets and five repository
  variables, and no change to a file.
- Every run that is not set up downloads and verifies herald's binary, a few
  seconds of each scheduled run.
- A Dependabot pull request moving herald's Action moves the release every
  job runs.
- The merge queue's job cannot read the Discord token or the marker key.

## Related

- [ADR-0342](0342-herald-announces-the-repository-and-runs-its-merge-queue-as-an-app-of-its-own.md): what herald announces here, and its merge App
