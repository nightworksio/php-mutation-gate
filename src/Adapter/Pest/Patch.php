<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest;

use NightWorksIO\MutationGate\Adapter\Pest\Recording\Twins;
use NightWorksIO\MutationGate\Adapter\Pest\Recording\Verdicts;
use NightWorksIO\MutationGate\Adapter\Pest\Split\OwnCovering;
use NightWorksIO\MutationGate\Adapter\Pest\Split\PartLines;
use NightWorksIO\MutationGate\Adapter\Pest\Split\Streams;
use NightWorksIO\MutationGate\Adapter\Pest\Warm\Booted;
use NightWorksIO\MutationGate\Adapter\Pest\Warm\Pool;
use NightWorksIO\MutationGate\Adapter\Process\LiveProcesses;
use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Composer\Hunk;
use NightWorksIO\MutationGate\Core\Composer\Package;
use NightWorksIO\MutationGate\Core\Composer\PackageFiles;
use NightWorksIO\MutationGate\Core\Composer\PackageSource;
use NightWorksIO\MutationGate\Core\Composer\VendorPatch;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\Verb;

use function sprintf;

/**
 * `pest:patch`: the changes to pest-plugin-mutate, and to Pest, the gate's
 * `pest.patch` setting relies on.
 * - A mutant's run selects exactly the tests that cover it, a row of a data
 *   set alone, a class or a data set named whole where they hold every test
 *   of it the map ran (see Selection::covering), not every row of their data
 *   sets, so it runs the tests its limit is sized from.
 * - A mutant's `--filter` too long to start a process with, or too large for
 *   PCRE to compile, is dropped (see Selection::passable), so the mutant runs
 *   every test its run loads, which can only kill more mutants; its limit is
 *   sized from those tests, and the run is recorded as unfiltered (see
 *   MutantTime). Under `pest.longFilter: set` its tests are named by their
 *   ids in a file instead, and it selects them exactly (see LongFilterSet).
 * - Given a coverage map another job wrote, the opening run is the canary
 *   group alone, and the map is copied in place of the one that run wrote.
 * - Each mutant is allowed the standard mutant limit of the own time of the
 *   tests its run runs, within the bounds the gate names (see MutantTime), not the
 *   time of the whole suite, and its run is stopped once no test of it has
 *   finished for its silence limit, the standard limit of its slowest test
 *   (see Silence).
 * - Given a list of native ids (see OnlyList), a run makes only those mutants.
 * - Given a list of pruned mutators (see PrunedFile), a run makes none of their
 *   mutants in the files it names.
 * - Where the gate records the run, a mutant that leaves its file as one made
 *   before it does is kept out of the run, and recorded as that one's twin
 *   (see Twins).
 * - Where the gate checks mutants before their tests, a mutant it rejected is
 *   tested without a run (see Verdicts).
 * - Where the gate holds subsumed mutants back, each it names runs after the
 *   others (see Verdicts, ADR-0079).
 * - Where the gate narrows a run, a mutant's own run loads only the test files
 *   its covering tests need (see CoveringFiles), not every test file, and the
 *   files it loads are recorded by the mutant's mutated copy.
 * - While the override serves a file, a path stats as it does without it: a
 *   link, dangling or not, by `lstat`, and a file the process cannot read as
 *   there. The override shipped reports both as missing, so a test that stats
 *   one fails in a mutant's run whatever the mutant changes. The override
 *   raises no warning of its own; PHP warns of a failed stat where the caller
 *   did not ask for quiet (`STREAM_URL_STAT_QUIET`), as it does without it.
 * - While the override serves a file, a lock is taken as asked: exclusive or
 *   shared, waiting or not, or let go. The override shipped takes every lock
 *   shared and waits for it, so two processes that each lock a file
 *   exclusively both hold it, and one that tests whether a lock is free
 *   finds it free though another holds it.
 * - How a mutant's own run that failed ended, its code and whether a signal
 *   ended it, is recorded by its mutated copy (see Ending).
 * - Where the gate names a directory for warm workers, each mutant's own run
 *   is asked of its place's worker, which runs it in a child forked from a
 *   process booted once (see Warm\Pool).
 * - In Pest itself, a child forked from a warm worker that booted the
 *   project keeps the test suite its worker built, skips the bootstrappers
 *   its worker ran, and finds each test file where its worker found it; the
 *   plugins boot once, in a tail's worker (ADR-0075) or in each child of a
 *   mutants' worker (ADR-0091); a booting worker leaves the kernel dump to
 *   each child, and a kernel shuts down only in the process that booted it
 *   (see Warm\Booted). An unbooted process runs as it ships.
 * - In Pest itself, a run that names its tests by their ids, with
 *   `--test-id-filter-file` or `--test-id-filter`, runs only those, as
 *   PHPUnit's own filter of its suite does; Pest's override of that filter
 *   ships without them, so it ran every test it loaded (ADR-0181).
 * - A file whose every class Composer autoloads, none loaded yet, is served
 *   with no override: an autoloader loads its mutated copy in its place (see
 *   ServedClasses). A mutant whose mutator is pinned by source is still
 *   served through the override, which shows its test the mutant's text.
 * - A mutant's own run tells the PHP processes its tests start of its
 *   mutant, so where `pest.childProcesses` serves, each of them runs the
 *   mutant too (see ServedChildren, ADR-0150).
 * - Where the gate asks for schemata, every mutant is made afresh, each
 *   file's mutants are compiled into one schema once they are made, and a
 *   mutant the schema switches is served the schema in its file's place,
 *   its switch in force, rather than its own copy (see Schemata and
 *   SchemaSwitch, ADR-0091).
 * - Where a run splits its streams, the mutants they can judge are judged
 *   first, and where it cuts its test files across its shards, a mutant a
 *   shard's part streams runs on its own, should a stream leave it, by the
 *   covering tests of that part alone (see Split\Streams, ADR-0117).
 * - Each file is parsed once while its mutants are made, each attempt at a
 *   mutant traversing a copy of that parse, and printed once for every
 *   mutant's diff (see ParsedSource).
 *
 * Applied as a VendorPatch: every anchor checked before anything is written.
 *
 * @internal
 */
final readonly class Patch
{
    /** The command that applies the patch. */
    public const string COMMAND = Verb::PestPatch->value;

    /** The files the patch changes, by their paths under pest-plugin-mutate's source directory. */
    private const string MUTATION_TEST = 'MutationTest.php';

    private const string MUTATE_PLUGIN = 'Plugins/Mutate.php';

    private const string TEST_RUNNER = 'Tester/MutationTestRunner.php';

    private const string STREAM_WRAPPER = 'Support/StreamWrapper.php';

    private const string GENERATOR = 'Support/MutationGenerator.php';

    private const string MUTATION = 'Mutation.php';

    private const string NODE_VISITOR = 'Support/NodeVisitor.php';

    private const string SPANNED_SHIPS = <<<'PHP'
                if ($this->linesToMutate !== [] && array_filter(
        PHP;

    private const string SPANNED_BECOMES = <<<'PHP'
                {MARK} a node's mutant is made where a line its mutant spans is one to mutate (ADR-0307).
                if ($this->linesToMutate !== [] && class_exists(\%1$s::class)) {
                    if (! \%1$s::touches($node, $this->linesToMutate)) {
                        return null;
                    }
                } elseif ($this->linesToMutate !== [] && array_filter(
        PHP;

    private const string LAST_SHIPS = <<<'PHP'
                $endLine = $originalNode->getEndLine();

                if (
        PHP;

    private const string LAST_BECOMES = <<<'PHP'
                {MARK} a mutant's last line is counted by the rule its making is filtered by (ADR-0307).
                $endLine = class_exists(\%1$s::class) ? \%1$s::lastOf($originalNode) : $originalNode->getEndLine();

                if (
                    ! class_exists(\%1$s::class) &&
        PHP;

    private const string PARSE_SHIPS = <<<'PHP'
                            $stmts = $parser->parse($contents);
        PHP;

    private const string PARSE_BECOMES = <<<'PHP'
                            {MARK} each attempt at a mutant traverses a copy of the file's one parse.
                            $stmts = class_exists(\%1$s::class)
                                ? \%1$s::statements($parser->parse(...), $contents)
                                : $parser->parse($contents);
        PHP;

    private const string TAKEN_SHIPS = <<<'PHP'
                $mutators = $this->filterMutators($mutators, $contents, $parser);
        PHP;

    private const string TAKEN_BECOMES = <<<'PHP'
                $mutators = $this->filterMutators($mutators, $contents, $parser);

                {MARK} no attempt is made with a mutator no node of the file can take.
                $mutators = class_exists(\%1$s::class)
                    ? \%1$s::taking(
                        $mutators,
                        static fn (string $mutator, Node $node): bool => $mutator::can($node), // @phpstan-ignore-line
                        $parser->parse(...),
                        $contents,
                    )
                    : $mutators;
        PHP;

    private const string PRINTED_SHIPS = <<<'PHP'
                $parser = PhpParserFactory::make();
                $orignalAst = $parser->parse($file->getContents());

                assert($orignalAst !== null);

                $newlyRenderedOriginalSource = (new Standard)->prettyPrintFile($orignalAst);
        PHP;

    private const string PRINTED_BECOMES = <<<'PHP'
                {MARK} the file's code is printed once for every mutant's diff.
                $parser = PhpParserFactory::make();
                $newlyRenderedOriginalSource = class_exists(\%1$s::class)
                    ? \%1$s::printed($parser->parse(...), $file->getContents())
                    : (new Standard)->prettyPrintFile($parser->parse($file->getContents()) ?? []);
        PHP;

    private const string AFRESH_SHIPS = <<<'PHP'
                    if ($cache->has($file, $contents, $linesToMutate, $mutator)) {
        PHP;

    private const string AFRESH_BECOMES = <<<'PHP'
                    {MARK} a run that compiles schemata makes every mutant afresh, its node at hand.
                    $afresh = class_exists(\%1$s::class) && \%1$s::areOn();
                    if (! $afresh && $cache->has($file, $contents, $linesToMutate, $mutator)) {
        PHP;

    private const string SITED_SHIPS = <<<'PHP'
                                modifiedAst: $modifiedAst,
                            );
        PHP;

    private const string SITED_BECOMES = <<<'PHP'
                                modifiedAst: $modifiedAst,
                            );

                            {MARK} each mutant's node and what replaced it, for its file's schema.
                            if ($afresh) {
                                $made = $newMutations[array_key_last($newMutations)];
                                \%1$s::sited($made, $this->originalNode, $this->modifiedNode ?? false);
                            }
        PHP;

    private const string COMPILED_SHIPS = <<<'PHP'
                // sort mutations by line number
        PHP;

    private const string COMPILED_BECOMES = <<<'PHP'
                {MARK} the file's schema, once every mutant of it is made.
                if ($mutations !== [] && class_exists(\%1$s::class) && \%1$s::areOn()) {
                    $copies = dirname($mutations[0]->modifiedSourcePath);
                    \%1$s::written((string) $file->getRealPath(), $contents, $copies);
                }

                // sort mutations by line number
        PHP;

    private const string SWITCHED_SHIPS = <<<'PHP'
                if ($processId !== null) {
                    $envs['PARATEST'] = '1';
        PHP;

    private const string SWITCHED_BECOMES = <<<'PHP'
                {MARK} a mutant its file's schema switches is told the schema and its switch's id.
                if (class_exists(\%1$s::class)) {
                    $envs = [...$envs, ...\%1$s::variablesOf($this->mutation)];
                }

                if ($processId !== null) {
                    $envs['PARATEST'] = '1';
        PHP;

    private const string SERVE_SHIPS = <<<'PHP'
                    // @phpstan-ignore-next-line
                    StreamWrapper::start(getenv(self::ENV_MUTATION_TESTING), (string) getenv(self::ENV_MUTATION_FILE));
        PHP;

    private const string SERVE_BECOMES = <<<'PHP'
                    {MARK} an autoloaded class is served with no wrapper, unless its mutator is pinned by source.
                    $original = (string) getenv(self::ENV_MUTATION_TESTING);
                    $copy = (string) getenv(self::ENV_MUTATION_FILE);
                    $pinned = (string) getenv('%2$s') !== '';

                    {MARK} a mutant its file's schema switches is served the schema, its switch in force.
                    $schema = (string) getenv('%4$s');
                    $on = (string) getenv('%5$s');

                    {MARK} the processes a mutant's tests start are told of the mutant, to serve it too.
                    if (class_exists(\%6$s::class)) {
                        \%6$s::tell($original, $copy, $schema, $on);
                    }

                    $copy = class_exists(\%3$s::class) ? \%3$s::inForce($original, $copy, $schema, $on) : $copy;

                    if ($copy !== '' && ($pinned || ! class_exists(\%1$s::class) || ! \%1$s::serve($original, $copy))) {
                        // @phpstan-ignore-next-line
                        StreamWrapper::start(getenv(self::ENV_MUTATION_TESTING), $copy);
                    }
        PHP;

    private const string STAT_SHIPS = <<<'PHP'
                    if (is_readable($path) === false) {
                        return false;
                    }

                    if (($flags & STREAM_URL_STAT_LINK) !== 0) {
                        return lstat($path);
                    }

                    return stat($path);
        PHP;

    private const string STAT_BECOMES = <<<'PHP'
                    {MARK} a path stats as without the override: a link by lstat, an unreadable file as there.
                    $link = ($flags & STREAM_URL_STAT_LINK) !== 0;

                    if (! file_exists($path) && ! ($link && is_link($path))) {
                        return false;
                    }

                    return $link ? lstat($path) : stat($path);
        PHP;

    private const string LOCK_SHIPS = <<<'PHP'
            public function stream_lock(int $operation): bool
            {
                return flock($this->resource, LOCK_SH);
            }
        PHP;

    private const string LOCK_BECOMES = <<<'PHP'
            public function stream_lock(int $operation): bool
            {
                {MARK} a lock is taken as asked, exclusive or shared, waiting or not, or let go;
                // asked with no operation, as a write with LOCK_EX asks first, it says that it can.
                $locking = $operation & (LOCK_SH | LOCK_EX | LOCK_UN | LOCK_NB);

                return $locking === 0 || flock($this->resource, $locking);
            }
        PHP;

    private const string FILTER_SHIPS = <<<'PHP'
                $process = new Process(
                    command: [
                        ...$filteredArguments,
                        '--bail',
                        '--filter="'.implode('|', $filters).'"',
                    ],
                    env: $envs,
        PHP;

    private const string FILTER_BECOMES = <<<'PHP'
                {MARK} a run selects exactly its covering tests, each row alone; a filter too long to pass is left out,
                // or its tests named by their ids in a file where the gate selects them so (ADR-0138).
                $filter = class_exists(\%1$s::class)
                    ? \%1$s::covering($covering, \%4$s::suite())->argument()
                    : '--filter="'.implode('|', $filters).'"';
                $passed = class_exists(\%1$s::class) ? \%1$s::passable($filter) : strlen($filter) < %2$d;

                {MARK} a mutant's run is asked of its place's warm worker, where the run has them, but
                // one a test of which reads the coverage driver runs alone, its pcov left as configured (ADR-0183).
                $reads = class_exists(\%6$s::class) && \%6$s::of($coveredLines)->readBy($covering);
                $pcov = class_exists(\%6$s::class) ? \%6$s::of($coveredLines)->variablesFor($covering) : [];
                $warm = $processId !== null && ! $reads && class_exists(\%3$s::class);
                $process = new Process(
                    command: [
                        ...($warm ? \%3$s::prefix($processId) : []),
                        ...$filteredArguments,
                        '--bail',
                        ...(class_exists(\%5$s::class)
                            ? \%5$s::arguments($covering, $filter)
                            : ($passed ? [$filter] : [])),
                    ],
                    env: [...$envs, ...$pcov],
        PHP;

    private const string CANARY_SHIPS = <<<'PHP'
                $mutationTestRunner->setStartTime(microtime(true));

                return $arguments;
        PHP;

    private const string CANARY_BECOMES = <<<'PHP'
                $mutationTestRunner->setStartTime(microtime(true));

                {MARK} with a shared coverage map, the opening run is the canary group.
                if ((string) getenv('%1$s') !== '') {
                    $arguments[] = '--group='.getenv('%2$s');
                }

                return $arguments;
        PHP;

    private const string MAP_SHIPS = <<<'PHP'
                    microtime(true) - $this->startTime
                );
        PHP;

    private const string MAP_BECOMES = <<<'PHP'
                    microtime(true) - $this->startTime
                );

                {MARK} a run that tables its files' change places makes each whole, and judges none (ADR-0306).
                if (class_exists(\%3$s::class) && \%3$s::isAsked()) {
                    return \%3$s::tabled(fn ($file, array $lines): array => Container::getInstance()
                        ->get(MutationGenerator::class)
                        ->generate(
                            file: $file,
                            mutators: $this->getConfiguration()->mutators,
                            linesToMutate: $lines,
                            classesToMutate: $this->getConfiguration()->everything
                                ? []
                                : $this->getConfiguration()->classes,
                        ));
                }

                {MARK} read the shared coverage map, and time mutants by its suite.
                if ((string) getenv('%1$s') !== '') {
                    $seconds = (float) getenv('%2$s');
                    $shared = (string) getenv('%1$s');

                    if ($seconds <= 0 || ! is_readable($shared) || ! copy($shared, Coverage::getPath())) {
                        $printer = Container::getInstance()->get(Printer::class);
                        $printer->reportError('mutation-gate could not read the shared coverage map.');

                        return 1;
                    }

                    $telemetry = Container::getInstance()->get(TelemetryRepository::class);
                    $telemetry->initialTestSuiteDuration($seconds);
                }
        PHP;

    private const string TIMES_SHIPS = <<<'PHP'
                $loadedCoverage = require $reportPath;
        PHP;

    private const string TIMES_BECOMES = <<<'PHP'
                $loadedCoverage = require $reportPath;

                {MARK} each test's seconds, as the map Pest loaded timed them, for each mutant's limit.
                if (class_exists(\%1$s::class) && is_array($loadedCoverage)) {
                    \%1$s::remember($loadedCoverage);
                }
        PHP;

    private const string LIMIT_SHIPS = <<<'PHP'
                    timeout: $this->calculateTimeout(),
        PHP;

    private const string LIMIT_BECOMES = <<<'PHP'
                    {MARK} the standard limit of the own time of the tests the run runs, under the gate's cap.
                    timeout: class_exists(\%1$s::class)
                        ? \%1$s::of($covering, $this->mutation->modifiedSourcePath, $this->calculateTimeout(), $filter)
                        : $this->calculateTimeout(),
        PHP;

    private const string WATCH_SHIPS = <<<'PHP'
                $process->start();

                $this->process = $process;
        PHP;

    private const string WATCH_BECOMES = <<<'PHP'
                $process->start();

                $this->process = $process;

                {MARK} a run no test finishes in for its silence limit is stopped (see Silence).
                if (class_exists(\%1$s::class)) {
                    \%1$s::watch(
                        $process,
                        $covering,
                        $this->mutation->modifiedSourcePath,
                        $filter,
                        $this->mutation->mutator,
                    );
                }
        PHP;

    private const string SILENCE_SHIPS = <<<'PHP'
                        $this->process->checkTimeout();

                        return false;
        PHP;

    private const string SILENCE_BECOMES = <<<'PHP'
                        $this->process->checkTimeout();

                        {MARK} stopped where no test finished for its silence limit (see Silence).
                        if (class_exists(\%1$s::class)) {
                            \%1$s::check($this->process, microtime(true));
                        }

                        return false;
        PHP;

    private const string ENDED_SHIPS = <<<'PHP'
                $this->updateResult(MutationTestResult::Tested);
        PHP;

    private const string ENDED_BECOMES = <<<'PHP'
                {MARK} how a failed own run ended, by its mutated copy (see Ending).
                if (class_exists(\%1$s::class)) {
                    \%1$s::record($this->process, $this->mutation->modifiedSourcePath);
                }

                $this->updateResult(MutationTestResult::Tested);
        PHP;

    private const string START_SHIPS = <<<'PHP'
                // TODO: we should pass the tests to run in another way, maybe via cache, mutation or env variable
        PHP;

    private const string START_BECOMES = <<<'PHP'
                {MARK} a mutant judged without a run keeps its result: one a split stream judged
                // (ADR-0117), and one the gate's static analysis rejected, which is tested (see Verdicts).
                if ($this->result !== MutationTestResult::None) {
                    return false;
                }

                if (class_exists(\%1$s::class) && \%1$s::rejects($this->mutation->modifiedSourcePath)) {
                    $this->updateResult(result: MutationTestResult::Tested);
                    Facade::instance()->emitter()->mutationTested($this);

                    return false;
                }

                // TODO: we should pass the tests to run in another way, maybe via cache, mutation or env variable
        PHP;

    private const string SPLIT_SHIPS = <<<'PHP'
                Facade::instance()->emitter()->startMutationSuite($mutationSuite);
        PHP;

    private const string SPLIT_BECOMES = <<<'PHP'
                Facade::instance()->emitter()->startMutationSuite($mutationSuite);

                {MARK} the mutants split streams can judge are judged first, before any runs on its own (ADR-0117).
                if (class_exists(\%1$s::class) && \%1$s::areOn()) {
                    \%1$s::judge(
                        $mutationSuite,
                        $coveredLines,
                        $this->originalArguments,
                        $this->getConfiguration()->processes,
                        $part instanceof \%2$s ? $part : \%3$s::value(),
                        new \%4$s(),
                    );
                }
        PHP;

    private const string ORDER_SHIPS = <<<'PHP'
                $this->runningTests = array_fill(1, $processes, null);
        PHP;

    private const string ORDER_BECOMES = <<<'PHP'
                {MARK} the mutants the gate holds back run after the others (see Verdicts).
                $tests = class_exists(\%1$s::class) ? \%1$s::ordered($tests) : $tests;
                $this->runningTests = array_fill(1, $processes, null);
        PHP;

    private const string ONLY_SHIPS = <<<'PHP'
                        $mutationSuite->repository->add($mutation);
        PHP;

    private const string ONLY_BECOMES = <<<'PHP'
                        {MARK} a run again makes only the mutants it names.
                        if ($only !== [] && ! isset($only[$mutation->id])) {
                            continue;
                        }

                        {MARK} no run of a mutant an earlier run already judged; its verdict is carried.
                        if (isset($settled[$mutation->id])) {
                            continue;
                        }

                        {MARK} no mutant of a mutator the gate prunes in a file it prunes it in.
                        if (
                            $pruned !== ''
                            && \%1$s::leavesOut($pruned, (string) $mutation->file->getRealPath(), $mutation->mutator)
                        ) {
                            continue;
                        }

                        {MARK} one run for mutants that leave their file alike, the first's verdict each one's.
                        if ($recorded !== '' && \%2$s::isTwin($mutation, $recorded)) {
                            continue;
                        }

                        $mutationSuite->repository->add($mutation);
        PHP;

    private const string LISTED_SHIPS = <<<'PHP'
                foreach ($files as $file) {
                    $linesToMutate = [];
        PHP;

    private const string LISTED_BECOMES = <<<'PHP'
                {MARK} the mutants a run again makes, read once; none for every mutant.
                $only = class_exists(\%1$s::class) ? \%1$s::in((string) getenv('%2$s')) : [];

                {MARK} the mutants an earlier run already judged, read once; none for every mutant.
                $settled = class_exists(\%1$s::class) ? \%1$s::in((string) getenv('%9$s')) : [];

                {MARK} the list of mutators pruned in unchanged files; none for every mutant.
                $pruned = class_exists(\%3$s::class) ? (string) getenv('%4$s') : '';

                {MARK} the file the gate records the run in; none where it records nothing.
                $recorded = class_exists(\%5$s::class) ? (string) getenv('%6$s') : '';

                {MARK} the lines a part of a cut run's tests makes mutants on; none where the run is not cut.
                $part = class_exists(\%8$s::class) ? \%8$s::ofRun($files, $coveredLines) : null;

                {MARK} every file's mutants made side by side, a share for each core, before any is taken.
                $made = class_exists(\%7$s::class) ? \%7$s::made(
                    $files,
                    fn ($file): array|false => ! $this->getConfiguration()->coveredOnly
                        ? ($part instanceof \%8$s ? $part->of($file, $coveredLines[$file->getRealPath()] ?? []) : [])
                        : (isset($coveredLines[$file->getRealPath()])
                            ? array_keys($coveredLines[$file->getRealPath()])
                            : false),
                    fn ($file, array $lines): array => $generator->generate(
                        file: $file,
                        mutators: $this->getConfiguration()->mutators,
                        linesToMutate: $lines,
                        classesToMutate: $this->getConfiguration()->everything
                            ? []
                            : $this->getConfiguration()->classes,
                    ),
                    $part instanceof \%8$s && ! $this->getConfiguration()->coveredOnly,
                ) : null;

                foreach ($files as $file) {
                    $linesToMutate = [];
        PHP;

    private const string MADE_SHIPS = <<<'PHP'
                    foreach ($generator->generate(
                        file: $file,
        PHP;

    private const string MADE_BECOMES = <<<'PHP'
                    {MARK} a file's mutants are taken as a child made them; any other's are made here.
                    foreach ($made !== null ? $made->of($file, $linesToMutate) : $generator->generate(
                        file: $file,
        PHP;

    private const string COVERING_SHIPS = <<<'PHP'
                $filters = [];
                foreach (range($this->mutation->startLine, $this->mutation->endLine) as $lineNumber) {
                    foreach ($coveredLines[$this->mutation->file->getRealPath()][$lineNumber] ?? [] as $test) {
        PHP;

    private const string COVERING_BECOMES = <<<'PHP'
                {MARK} the tests that cover the mutant, gathered as Pest builds its filter.
                $filters = [];
                $covering = [];
                foreach (range($this->mutation->startLine, $this->mutation->endLine) as $lineNumber) {
                    foreach ($coveredLines[$this->mutation->file->getRealPath()][$lineNumber] ?? [] as $test) {
                        $covering[] = $test;
        PHP;

    private const string NARROWED_SHIPS = <<<'PHP'
                $filters = array_unique($filters);
        PHP;

    private const string NARROWED_BECOMES = <<<'PHP'
                $filters = array_unique($filters);

                {MARK} a mutant a shard's part of the test files streams runs on its own by that part's tests.
                $covering = class_exists(\%1$s::class) ? \%1$s::of($this->mutation, $covering) : $covering;
        PHP;

    private const string PATHS_SHIPS = <<<'PHP'
                $envs = [
                    Mutate::ENV_MUTATION_TESTING => $this->mutation->file->getRealPath(),
        PHP;

    private const string PATHS_BECOMES = <<<'PHP'
                {MARK} a mutant's own run loads only the test files its covering tests need.
                if (class_exists(\%1$s::class)) {
                    $originalArguments = [
                        ...$originalArguments,
                        ...\%1$s::of($covering, $this->mutation->modifiedSourcePath),
                    ];
                }

                $envs = [
                    Mutate::ENV_MUTATION_TESTING => $this->mutation->file->getRealPath(),
        PHP;

    private const string PINNED_SHIPS = <<<'PHP'
                    Mutate::ENV_MUTATION_FILE => $this->mutation->modifiedSourcePath,
                ];
        PHP;

    private const string PINNED_BECOMES = <<<'PHP'
                    Mutate::ENV_MUTATION_FILE => $this->mutation->modifiedSourcePath,
                ];

                {MARK} a mutant whose mutator is pinned by source is served through the wrapper its test reads it by.
                if (class_exists(\%1$s::class) && \%1$s::isPinnedBySource($this->mutation->mutator)) {
                    $envs['%2$s'] = '1';
                }
        PHP;

    /** Pest's own script, Kernel and test suite loader, by their paths from its source directory (ADR-0075). */
    private const string PEST_SCRIPT = '../bin/pest';

    private const string KERNEL = 'Kernel.php';

    private const string LOADER = '../overrides/Runner/TestSuiteLoader.php';

    private const string SUITE_SHIPS = <<<'PHP'
            $testSuite = TestSuite::getInstance(
        PHP;

    private const string SUITE_BECOMES = <<<'PHP'
            {MARK} a child of a booted worker keeps the test suite its worker built.
            $testSuite = class_exists(\%1$s::class, false) && \%1$s::isForked()
                ? TestSuite::getInstance()
                : TestSuite::getInstance(
        PHP;

    private const string BOOTSTRAPPERS_SHIPS = <<<'PHP'
                foreach (self::BOOTSTRAPPERS as $bootstrapper) {
        PHP;

    private const string BOOTSTRAPPERS_BECOMES = <<<'PHP'
                {MARK} a booted worker's child skips what its worker ran, and the worker leaves the kernel dump to it.
                foreach (self::BOOTSTRAPPERS as $bootstrapper) {
                    if (class_exists(\%1$s::class, false) && \%1$s::skips($bootstrapper)) {
                        continue;
                    }

        PHP;

    private const string PLUGINS_SHIPS = <<<'PHP'
                CallsBoot::execute();
        PHP;

    private const string PLUGINS_BECOMES = <<<'PHP'
                {MARK} plugins boot once: in a tail's booted worker, or in each child of a mutants' worker.
                if (! class_exists(\%1$s::class, false) || \%1$s::bootsPlugins()) {
                    CallsBoot::execute();
                }
        PHP;

    private const string SHUTDOWN_SHIPS = <<<'PHP'
                register_shutdown_function($kernel->shutdown(...));
        PHP;

    private const string SHUTDOWN_BECOMES = <<<'PHP'
                {MARK} a kernel shuts down in the process that booted it, and not in a child forked from it.
                $booter = getmypid();
                register_shutdown_function(static function () use ($kernel, $booter): void {
                    if (getmypid() === $booter) {
                        $kernel->shutdown();
                    }
                });
        PHP;

    private const string LOAD_SHIPS = <<<'PHP'
            public function load(string $suiteClassFile): ReflectionClass
            {
                $suiteClassName = $this->classNameFromFileName($suiteClassFile);
        PHP;

    private const string LOAD_BECOMES = <<<'PHP'
            {MARK} a booted worker's child finds a test file where its worker found it, and a booting worker keeps it.
            public function load(string $suiteClassFile): ReflectionClass
            {
                $booted = class_exists(\%1$s::class, false) ? \%1$s::loaded($suiteClassFile) : '';
                $class = $booted !== '' ? new ReflectionClass($booted) : $this->loadedHere($suiteClassFile);

                if (class_exists(\%1$s::class, false)) {
                    \%1$s::kept($suiteClassFile, $class->getName());
                }

                return $class;
            }

            private function loadedHere(string $suiteClassFile): ReflectionClass
            {
                $suiteClassName = $this->classNameFromFileName($suiteClassFile);
        PHP;

    private const string FILTERING = '../overrides/TextUI/TestSuiteFilterProcessor.php';

    private const string FILTERED_SHIPS = <<<'PHP'
                if (! $configuration->hasFilter() &&
        PHP;

    private const string FILTERED_BECOMES = <<<'PHP'
                {MARK} a run that names its tests by their ids filters its suite to them (ADR-0181).
                if (! $configuration->hasFilter() &&
                    ! $configuration->hasTestIdFilterFile() &&
                    ! $configuration->hasTestIdFilter() &&
        PHP;

    private const string IDS_SHIPS = <<<'PHP'
                if ($configuration->hasFilter()) {
                    $factory->addIncludeNameFilter(
        PHP;

    private const string IDS_BECOMES = <<<'PHP'
                {MARK} the tests a run names by their ids, in a file or alone, are the only ones it runs (ADR-0181).
                $named = $configuration->hasTestIdFilterFile()
                    ? @file($configuration->testIdFilterFile(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)
                    : [];

                if ($named === false) {
                    throw new RuntimeException('Cannot read from '.$configuration->testIdFilterFile());
                }

                $named = [...$named, ...($configuration->hasTestIdFilter() ? [$configuration->testIdFilter()] : [])];

                if ($named !== []) {
                    $factory->addTestIdFilter($named);
                }

                if ($configuration->hasFilter()) {
                    $factory->addIncludeNameFilter(
        PHP;

    /** Patch pest-plugin-mutate and Pest in a vendor directory, and say what was done. */
    public static function applyIn(string $vendor, PackageFiles $files): string|CannotJudge
    {
        return PackageSource::of($files)->applyIn($vendor, self::patch(), self::pestPatch());
    }

    /**
     * What patching pest-plugin-mutate and Pest in a vendor directory would write, writing nothing: each file it
     * changes, by its path, with the source it would hold; or why they cannot be patched.
     *
     * @return array<string, string>|CannotJudge
     */
    public static function plannedIn(string $vendor, PackageFiles $files): array|CannotJudge
    {
        return PackageSource::of($files)->planned($vendor, self::patch(), self::pestPatch());
    }

    /** Whether pest-plugin-mutate and Pest in a vendor directory carry every hunk, and none another version wrote. */
    public static function isAppliedIn(string $vendor, PackageFiles $files): bool
    {
        return PackageSource::of($files)->isAppliedIn($vendor, self::patch(), self::pestPatch());
    }

    private static function patch(): VendorPatch
    {
        return VendorPatch::of(self::COMMAND, Package::PestMutate->value, ...self::hunks());
    }

    /**
     * Pest's own, which a booted warm worker of the verification tail relies on (ADR-0075), and whose filter of its
     * suite selects the tests a run names by their ids (ADR-0181).
     */
    private static function pestPatch(): VendorPatch
    {
        return VendorPatch::of(
            self::COMMAND,
            Package::Pest->value,
            Hunk::in(self::PEST_SCRIPT, self::SUITE_SHIPS, sprintf(self::SUITE_BECOMES, Booted::class)),
            Hunk::in(self::KERNEL, self::BOOTSTRAPPERS_SHIPS, sprintf(self::BOOTSTRAPPERS_BECOMES, Booted::class)),
            Hunk::in(self::KERNEL, self::PLUGINS_SHIPS, sprintf(self::PLUGINS_BECOMES, Booted::class)),
            Hunk::in(self::KERNEL, self::SHUTDOWN_SHIPS, self::SHUTDOWN_BECOMES),
            Hunk::in(self::LOADER, self::LOAD_SHIPS, sprintf(self::LOAD_BECOMES, Booted::class)),
            Hunk::in(self::FILTERING, self::FILTERED_SHIPS, self::FILTERED_BECOMES),
            Hunk::in(self::FILTERING, self::IDS_SHIPS, self::IDS_BECOMES),
        );
    }

    /** @return list<Hunk> */
    private static function hunks(): array
    {
        return [
            Hunk::in(
                self::MUTATION_TEST,
                self::FILTER_SHIPS,
                sprintf(
                    self::FILTER_BECOMES,
                    Selection::class,
                    Ceiling::BYTES,
                    Pool::class,
                    LoadedMap::class,
                    LongFilterSet::class,
                    PcovTests::class,
                ),
            ),
            Hunk::in(self::MUTATION_TEST, self::START_SHIPS, sprintf(self::START_BECOMES, Verdicts::class)),
            Hunk::in(self::MUTATION_TEST, self::COVERING_SHIPS, self::COVERING_BECOMES),
            Hunk::in(self::MUTATION_TEST, self::NARROWED_SHIPS, sprintf(self::NARROWED_BECOMES, OwnCovering::class)),
            Hunk::in(self::MUTATION_TEST, self::PATHS_SHIPS, sprintf(self::PATHS_BECOMES, CoveringFiles::class)),
            Hunk::in(self::MUTATION_TEST, self::LIMIT_SHIPS, sprintf(self::LIMIT_BECOMES, MutantTime::class)),
            Hunk::in(self::MUTATION_TEST, self::WATCH_SHIPS, sprintf(self::WATCH_BECOMES, Silence::class)),
            Hunk::in(self::MUTATION_TEST, self::SILENCE_SHIPS, sprintf(self::SILENCE_BECOMES, Silence::class)),
            Hunk::in(self::MUTATION_TEST, self::ENDED_SHIPS, sprintf(self::ENDED_BECOMES, Ending::class)),
            Hunk::in(
                self::MUTATE_PLUGIN,
                self::CANARY_SHIPS,
                sprintf(self::CANARY_BECOMES, GateVariable::SharedCoverage->value, GateVariable::Canary->value),
            ),
            Hunk::in(
                self::TEST_RUNNER,
                self::MAP_SHIPS,
                sprintf(
                    self::MAP_BECOMES,
                    GateVariable::SharedCoverage->value,
                    GateVariable::SuiteSeconds->value,
                    ChangeTableMade::class,
                ),
            ),
            Hunk::in(
                self::TEST_RUNNER,
                self::TIMES_SHIPS,
                sprintf(self::TIMES_BECOMES, LoadedMap::class),
            ),
            Hunk::in(
                self::TEST_RUNNER,
                self::LISTED_SHIPS,
                sprintf(
                    self::LISTED_BECOMES,
                    OnlyList::class,
                    GateVariable::Only->value,
                    PrunedFile::class,
                    GateVariable::Pruned->value,
                    Twins::class,
                    GateVariable::Results->value,
                    SideBySideMutants::class,
                    PartLines::class,
                    GateVariable::Settled->value,
                ),
            ),
            Hunk::in(self::TEST_RUNNER, self::MADE_SHIPS, self::MADE_BECOMES),
            Hunk::in(self::TEST_RUNNER, self::ONLY_SHIPS, sprintf(self::ONLY_BECOMES, PrunedFile::class, Twins::class)),
            Hunk::in(self::TEST_RUNNER, self::ORDER_SHIPS, sprintf(self::ORDER_BECOMES, Verdicts::class)),
            Hunk::in(
                self::TEST_RUNNER,
                self::SPLIT_SHIPS,
                sprintf(self::SPLIT_BECOMES, Streams::class, PartLines::class, NotGiven::class, LiveProcesses::class),
            ),
            Hunk::in(
                self::MUTATE_PLUGIN,
                self::SERVE_SHIPS,
                sprintf(
                    self::SERVE_BECOMES,
                    ServedClasses::class,
                    GateVariable::SourcePinned->value,
                    SchemaSwitch::class,
                    GateVariable::Schema->value,
                    GateVariable::SchemaOn->value,
                    ServedChildren::class,
                ),
            ),
            Hunk::in(
                self::MUTATION_TEST,
                self::PINNED_SHIPS,
                sprintf(self::PINNED_BECOMES, Bridged::class, GateVariable::SourcePinned->value),
            ),
            Hunk::in(self::STREAM_WRAPPER, self::STAT_SHIPS, self::STAT_BECOMES),
            Hunk::in(self::STREAM_WRAPPER, self::LOCK_SHIPS, self::LOCK_BECOMES),
            Hunk::in(self::GENERATOR, self::AFRESH_SHIPS, sprintf(self::AFRESH_BECOMES, Schemata::class)),
            Hunk::in(self::GENERATOR, self::SITED_SHIPS, sprintf(self::SITED_BECOMES, Schemata::class)),
            Hunk::in(self::GENERATOR, self::COMPILED_SHIPS, sprintf(self::COMPILED_BECOMES, Schemata::class)),
            Hunk::in(self::GENERATOR, self::PARSE_SHIPS, sprintf(self::PARSE_BECOMES, ParsedSource::class)),
            Hunk::in(self::GENERATOR, self::TAKEN_SHIPS, sprintf(self::TAKEN_BECOMES, ParsedSource::class)),
            Hunk::in(self::MUTATION, self::PRINTED_SHIPS, sprintf(self::PRINTED_BECOMES, ParsedSource::class)),
            Hunk::in(self::MUTATION, self::LAST_SHIPS, sprintf(self::LAST_BECOMES, MutantSpan::class)),
            Hunk::in(self::NODE_VISITOR, self::SPANNED_SHIPS, sprintf(self::SPANNED_BECOMES, MutantSpan::class)),
            Hunk::in(self::MUTATION_TEST, self::SWITCHED_SHIPS, sprintf(self::SWITCHED_BECOMES, Schemata::class)),
        ];
    }
}
