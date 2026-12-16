# ADR-0360: A test's PHP processes count the lines they run as the test's

**Status:** Accepted
**Date:** 2026-12-15

## Context

The gate maps each test to the lines it runs from the coverage run's PHP
report, which php-code-coverage writes from the process that runs the
test. Code that runs only in a PHP process a test starts, a command-line
tool, a fixture project's runner, a worker it spawns, is in no test's map.
A mutant there is never reached, and a hold on such code fails: the
holding tests run no line of what they hold (ADR-0005), though they run
every line of it in the processes they start.

ADR-0150 serves a mutant to those processes, so a test can kill it there,
but only once the map names the test.

The gate's own suite meets this: the runner contract runs PhpSpec 9's
in-runner code only in the phpspec process a contract test starts. Its CI
already credits such lines to their test with a script of its own
(`scripts/process-coverage.php`); a run the gate starts itself, locally or
for a held unit, has no such script.

## Decision

1. **`pest.childCoverage`, `off` by default, `counted` counts the lines a
   test's PHP processes run as the test's**, in every coverage run the
   gate starts for the `pest` runner. It affects results, so it is in
   every proof's key (ADR-0007).
2. **Each test names itself to the processes it starts.** Where it is
   `counted`, the run's command carries `MUTATION_GATE_CHILD_LINES`, and
   the gate's Pest plugin sets `LINES_RUN_FOR_TEST` to the running test's
   id from its preparation to its end, as the map names it, in every
   process of the run that runs tests. No run withholds that variable, so
   it reaches what a gate the test runs starts too.
3. **Every PHP process of the run scans one more ini file.** It turns
   pcov on, collecting from where the run's own processes collect, and
   prepends a script that the gate writes beside the map, with nothing of
   an earlier run's left there. The script first runs any file the
   project's PHP prepends already, so a gate serving a mutant to the
   process does so before anything loads; then it loads ChildRecording's
   file by path, before any autoloader, so ChildRecording names no other
   class of the gate.
4. **A process records only as a test's.** Where `LINES_RUN_FOR_TEST`
   names a test, the script starts pcov, which the ini file turned on, as
   the coverage run measures with pcov, and once every other shutdown
   function ran it writes the lines it ran, with the test, to a file of
   its own, whole or not at all. A process started before or between
   tests, one given a `--coverage` option, which measures itself, and one
   where pcov is off record nothing. A process two scripts record in, as
   where a gate measures a test that starts a gate of its own, collects
   once, since pcov hands its lines to the first collection only, and
   writes them to each script's directory with that script's test.
5. **The map takes the lines on lines it holds.** Reading the report, the
   gate adds each test to every line its processes ran that the report
   holds as executable, for a test the report lists; a file the report
   does not hold gains nothing. Holding suites keep only the lines inside
   what they hold, as for any line (ADR-0005), which bounds what a test
   that starts the whole gate adds.

### Settings

| Setting | Values | Default | Effect |
|---|---|---|---|
| `pest.childCoverage` | `off`, `counted` | `off` | affects results; keyed |

## Why no verdict moves

- **A covering test is still a test that ran the line.** A process the
  test started ran it while the test ran.
- **A kill is still a test failing.** The map only chooses which tests a
  mutant runs against; ADR-0150 decides what those processes run.
- **`off` is what every run did before.** Under `off` no ini file is
  scanned and no variable is read.

## Alternatives considered

| Alternative | Why not |
|---|---|
| Leave it to each project's own script | A run the gate starts, locally or for a held unit, would still miss the lines, and every project would write the script again. |
| Record every process of the run, by its parent | A process cannot tell which test started it but by what it is told; a process started between tests belongs to none. |
| Merge lines of files the report does not hold | The report alone knows which lines are executable; a line it does not hold cannot be mutated as covered. |

## Consequences

- A test that runs code in a process of its own judges that code's
  mutants, where the run counts its processes' lines.
- A process killed before it ends, one that sets its own
  `auto_prepend_file` or starts PHP with an empty environment, and the
  processes of a coverage run a test starts that counts its own children
  record nothing for the test.
- Every process of a counted run compiles with pcov on, which costs time
  in the coverage run only.

## Related

- [ADR-0005](0005-what-a-change-reaches-is-what-is-mutated.md)
- [ADR-0007](0007-a-proof-is-keyed-by-everything-its-verdict-reads.md)
- [ADR-0150](0150-a-mutant-reaches-the-php-processes-its-tests-start.md)
