# ADR-0352: The image is published for each PHP the gate supports, and the suite runs on the newest

**Status:** Accepted
**Date:** 2026-12-10
**Amends:** [0022](0022-survivors-reach-their-owners-and-a-merge-queue-trusts-no-pull-requests-own-proofs.md): decision 13, the image's tags and the PHP it is built from

## Context

- The package requires PHP `^8.4`, so it admits 8.4, 8.5 and 8.6. CI ran the
  suite on 8.5 and, against the lowest dependencies, on 8.4. Nothing ran it on
  8.6.
- ADR-0022 decision 13 builds one image, `FROM php:8.5-cli`, tagged
  `<version>`, `<major>.<minor>` and `<major>`. The image runs the project's
  own tests, so a project on another PHP gets a gate that runs its suite on a
  PHP it does not use.
- Outbreak's extension is built for each PHP minor the package supports
  (ADR-0130), for 8.4 and 8.5.
- pcov 1.0.12, the last release, does not build on PHP 8.6: 8.6 removed
  `INI_STR`. krakjoe/pcov's main branch builds on 8.6 from commit `3795c0856`
  on. Docker's `php:8.6-cli` image ships no `pecl`.
- Docker's `ADD --checksum` refuses a download whose SHA-256 differs, and
  `docker-php-ext-install` builds an extension laid under
  `/usr/src/php/ext/<name>`.
- Dependabot's `docker` ecosystem updates every `FROM` it finds and can be
  told to ignore minor and major updates of one image.

## Decision

1. **The image is built for PHP 8.4, 8.5 and 8.6.** The Dockerfile names a
   stage for each, pinned by digest, and `ARG PHP` picks one; it defaults to
   8.5. Dependabot keeps each stage's digest, and ignores minor and major
   updates of `php`, so a stage keeps its minor and a new PHP is a stage added
   by hand.
2. **Each image is tagged with its PHP.** A release publishes
   `<version>-php<php>`, `<major>.<minor>-php<php>` and `<major>-php<php>` for
   each, each multi-arch with its own provenance attestation. The image of the
   Dockerfile's default PHP also takes `<version>`, `<major>.<minor>` and
   `<major>`, as before. The release reads that default from the Dockerfile's
   `ARG PHP`, so it is declared once.
3. **pcov is built from a pinned commit.** The image downloads
   krakjoe/pcov at `3795c08561d69ca7f55f693492de59a65a6a182d`, checked by its
   SHA-256, and builds it with `docker-php-ext-install`, on every PHP alike.
   It moves to a release once one builds on every PHP the image carries.
4. **The suite runs on the newest PHP.** A `newest PHP` job runs it on 8.6
   against the locked dependencies, as `lowest dependencies` runs it on 8.4
   against the oldest. Both are jobs of `range.yml`, which ci.yml calls, so
   their checks are `range / newest PHP` and `range / lowest dependencies`.
   Outbreak's extension is built for 8.6 as well, with ext-php-rs 0.16.5, the
   first release that accepts PHP 8.6's API.
5. **The image job of CI builds every PHP on every platform**, so a release
   never builds one for the first time.

## Consequences

- A project picks the image of its own PHP; one that pins `<major>` keeps
  8.5, as before.
- A release pushes six platform images and three indexes instead of two and
  one.
- pcov comes from an unreleased commit until a release builds on 8.6; the
  checksum makes that commit's tarball the only one the image takes.

## Alternatives

| Alternative | Why not |
|---|---|
| **Move the one image to 8.6** | Projects on 8.4 and 8.5 would run their suites on a PHP they do not use, and the plain tags would change PHP under whoever pins them. |
| **Keep one image on 8.5** | A project on 8.6 has no image that runs its suite on its PHP. |
| **pcov 1.0.12 from PECL for 8.4 and 8.5, the commit for 8.6** | Two ways to install one extension, and 8.6 has no `pecl` to keep them alike. |
