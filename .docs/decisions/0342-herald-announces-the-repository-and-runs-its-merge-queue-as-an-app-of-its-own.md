# ADR-0342: herald announces the repository and runs its merge queue as an App of its own

**Status:** Accepted
**Date:** 2026-12-05
**Amends:** [0019](0019-contributor-automation-runs-no-pull-request-content-where-it-can-write.md): its identities, by herald's merge App

## Context

The repository sends no notification of its own. A release, a new image, a
red run on `main`, a code scanning or Dependabot alert and a new issue are
seen only by reading GitHub. Pull requests wait on their one maintainer with
nothing to remind him, and each is merged by hand once its checks pass.

[herald](https://github.com/nightworksio/herald) announces what a forge does
to chat and email from one config, keeps a view of the open pull requests,
nudges those waiting on review, and runs a merge queue of its own. It runs
as a GitHub Action, which downloads a release's binary and checks it against
its attested provenance, and as a container image.

Three facts shape where it runs:

- A release published with a job's own token starts no workflow, so no
  workflow runs on this repository's `release` events.
- The Actions cache keeps entries apart for each ref, and a run reads only
  its own ref's and the default branch's: a run on a release tag does not
  see what a run on `main` saved, nor `main` the tag's.
- herald's Action runs `announce`, `poll` and `housekeep`. Its merge queue is
  run by `herald merge-queue --apply`, which only the binary and the image
  run, and which reaches no Actions cache.

## Decision

1. **The announcements.** `.github/herald/herald.toml`, run by herald's
   Action at the commit of its `v0.1.0` tag, running that release's attested
   binary, keeps its records in the Actions cache, sealed with
   `HERALD_STORE_KEY`. It announces:

   | What | Where |
   |------|-------|
   | Each release | Discord, the repository's announce channel, with a thread and a pin; email to the maintainer by Gmail's SMTP, held from 19:00 to 08:00 and at weekends in Europe/Amsterdam |
   | Each image version `X.Y.Z`, not its moving `X.Y` and `X` tags | Discord, the build channel |
   | Each issue opened | Discord, the build channel |
   | A failed, timed out or unstarted run of `ci`, `canary` or `claim race` on `main` | Discord, the maintainers' channel, said to be private |
   | Each code scanning and Dependabot alert raised or reopened | Discord, the maintainers' channel, said to be private |

   The job's own token reads the repository, its runs and its alerts. Package
   versions are read by a source of their own, with a classic token holding
   `read:packages`, the one credential GitHub documents for listing packages.

2. **Where they run.** `herald.yml` runs every hour on `main`: it polls and
   keeps house. Once a release and its image are published, `release.yml`'s
   `announce` job dispatches `herald.yml` on `main` with the release's tag,
   which announces it there, so its record sits where the hourly poll reads
   it and the release is announced once.

3. **The pull requests.** `.github/herald/queue.toml` keeps its records on
   the branch `herald-state`, sealed with `HERALD_QUEUE_STORE_KEY`, written
   with the job's own token. `herald.yml` polls it every hour:
   - each open pull request waiting on review past 2 days and past 7 days is
     nudged at 09:00 on weekdays (`herald:review-reminders`);
   - a report of the open pull requests, their predicted conflicts, a base
     that fails one check on three or more of them, and the runners'
     capacity, at 08:00 on weekdays, to the maintainers' channel;
   - each pull request that left the merge queue for a failure of its own is
     told there.

4. **The merge queue.** herald's own serial queue on `main`
   (`herald:merge-queue-small-team`): a writer labels a pull request
   `herald:merge`; herald brings it up to date by merging `main` into it,
   waits for its checks, and squash-merges it. Removing the label takes it
   out. `herald-merge.yml` takes the queue's next step every fifteen minutes,
   running herald's image pinned by its digest, once its provenance is checked
   against herald's release workflow at the same tag.

5. **herald's merge App.** The queue writes as a GitHub App of its own,
   owned by the organisation, installed on this repository only, with
   Contents and Pull requests (read and write) and Metadata (read), no
   webhook and no events. herald mints each step's token for this repository
   with that step's permissions alone.

6. **The environment.** Every secret herald reads lives in the environment
   `herald`, whose deployment policy allows `main` alone. Each job names the
   secrets it hands on, and until the environment holds them it says which
   are missing and succeeds.

## Alternatives considered

| Option | Why it lost |
|--------|-------------|
| **Announce in `release.yml`, on the tag** | The tag's run saves its record where `main`'s runs never read it, so the hourly poll would announce the release a second time. |
| **One config, kept on the branch** | The release announcement and the hourly poll are what the Actions cache keeps with no branch to write; the image, which runs the merge queue, cannot reach the cache, so the queue keeps its own records on a branch. |
| **GitHub's merge queue** | Every required check would need a `merge_group` trigger, and the gate's own run would run again on each group. herald's own queue proves each pull request on the `main` it merges into with the checks `pull_request` already runs. |
| **`mutation-gate-bot` merges** | Its key would both write pull requests' branches and merge into `main`, so one stolen key would do both. |
| **A fine-grained token merges** | It belongs to a person, and its merges are theirs; an App belongs to the organisation and mints a token per step narrowed to it. |

## Consequences

- The repository has a third identity: herald's merge App merges into
  `main`. The bot's App still writes only pull requests' own branches
  ([ADR-0110](0110-the-bot-s-app-writes-only-a-pull-request-s-own-branch-and-moves-the-release-line.md)).
- Every protection of `main` still applies to the queue's merges, its
  required checks and signatures among them: the queue merges only where
  GitHub lets it.
- A step waits for the next run, so a labelled pull request is merged within
  about fifteen minutes of its checks passing, and GitHub can delay a
  scheduled run under load.
- Until the environment and the App exist, the workflows do nothing and stay
  green.
- herald moves by hand: the Action's commit, the release it runs and the
  image's digest name one release of herald, and Dependabot would move the
  commit alone, so it leaves `nightworksio/herald` out.

## Related

- [ADR-0019](0019-contributor-automation-runs-no-pull-request-content-where-it-can-write.md): the bot and its identities
- [ADR-0110](0110-the-bot-s-app-writes-only-a-pull-request-s-own-branch-and-moves-the-release-line.md): the bot's App
- [ADR-0022](0022-survivors-reach-their-owners-and-a-merge-queue-trusts-no-pull-requests-own-proofs.md): what the gate trusts in a merge queue
