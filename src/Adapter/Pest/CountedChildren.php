<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Adapter\Pest;

use function array_filter;
use function array_key_exists;
use function array_values;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function glob;
use function is_array;
use function is_dir;
use function is_file;
use function mkdir;

use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\Config\ChildCoverage;
use NightWorksIO\MutationGate\Core\Coverage\ChildLines;
use NightWorksIO\MutationGate\Core\Format\Node;
use NightWorksIO\MutationGate\Core\Format\NotInShape;
use NightWorksIO\MutationGate\Core\NotGiven;
use NightWorksIO\MutationGate\Core\OwnArchive;
use NightWorksIO\MutationGate\Core\Runner\IniPath;
use NightWorksIO\MutationGate\Core\Runner\MemoryCap;
use NightWorksIO\MutationGate\Core\Runner\PcovReach;

use function rmdir;
use function sprintf;
use function unlink;
use function var_export;

/**
 * The PHP processes a coverage run's tests start, each recording the lines
 * it runs as the test's that started it (ADR-0360): where
 * `pest.childCoverage` counts them, an ini file every PHP process of the run
 * scans turns pcov on and prepends a script that starts ChildRecording, and
 * the lines the processes wrote are taken back once the run ends. The script
 * first runs any file the project's PHP prepends already, so a gate that
 * serves a mutant to the process does so before it loads anything, and then
 * loads ChildRecording's file by path, before any autoloader.
 *
 * @internal
 */
final readonly class CountedChildren
{
    /** The directory beside the run's map that holds the ini file, the script and the lines. */
    private const string DIRECTORY = 'child-lines';

    /** The directory the processes write their lines to, in DIRECTORY. */
    private const string LINES = 'by-test';

    private const string INI = 'child-lines.ini';

    private const string SCRIPT = 'child-lines.php';

    private const string RECORDING = 'ChildRecording.php';

    /** pcov on, collecting from where the run's own processes collect, and the script prepended. */
    private const string SETTINGS = <<<'INI'
        pcov.enabled=1
        pcov.directory="%1$s"
        pcov.exclude="%2$s"
        auto_prepend_file="%3$s"

        INI;

    /** What PHP prepends already, then what the script loads and the recording it starts. */
    private const string SCRIPTED = <<<'SCRIPT'
        <?php

        declare(strict_types=1);

        %1$s%2$srequire_once %3$s;
        \%4$s::recording(%5$s);

        SCRIPT;

    /** How the script runs the file PHP prepends already. */
    private const string PREPENDING = "require %s;\n";

    /** Every whole file of lines in a directory. */
    private const string WRITTEN = '%s/*.json';

    /** Every file in a directory. */
    private const string EVERY = '%s/*';

    private const string UNWRITTEN
        = 'The script that records the lines the processes of a test run cannot be written to %s.';

    private const string UNPREPENDABLE
        = 'PHP cannot read %s in an ini file: it reads a ", a ${ or a \\ in a value as ini syntax.';

    private function __construct(private string|NotGiven $directory)
    {
    }

    /**
     * The ini file and script written beside a coverage run's map, with no
     * earlier run's lines left there, where `pest.childCoverage` counts the
     * lines of a test's processes; none otherwise; or why they cannot be
     * written. The script runs the file the project's PHP prepends, where it
     * prepends one, and under the gate's PHAR loads the archive's autoloader.
     */
    public static function beside(
        string $map,
        ChildCoverage $counting,
        PcovReach $reach,
        string $prepended,
        OwnArchive|NotGiven $archive,
    ): self|CannotJudge {
        $directory = sprintf('%s/%s', $map, self::DIRECTORY);
        new self($directory)->remove();

        if ($counting === ChildCoverage::Off) {
            return new self(NotGiven::value());
        }

        $script = sprintf('%s/%s', $directory, self::SCRIPT);
        $settings = [...$reach->settings(), $script];
        $unread = array_values(array_filter($settings, static fn(string $value): bool => ! IniPath::isPlain($value)));

        if ($unread !== []) {
            return CannotJudge::because(sprintf(self::UNPREPENDABLE, $unread[0]));
        }

        $lines = self::linesIn($directory);
        $ini = sprintf('%s/%s', $directory, self::INI);
        $written = mkdir($lines, recursive: true)
            && file_put_contents($script, self::script($lines, $prepended, $archive)) !== false
            && file_put_contents($ini, sprintf(self::SETTINGS, ...$settings)) !== false;

        return $written ? new self($directory) : CannotJudge::because(sprintf(self::UNWRITTEN, $directory));
    }

    /** The directory the processes of a run whose map is in this directory write their lines to. */
    public static function linesBeside(string $map): string
    {
        return self::linesIn(sprintf('%s/%s', $map, self::DIRECTORY));
    }

    /**
     * The lines the processes of a run whose map is in this directory ran,
     * each as its test's, none where none wrote; with the ini file, the
     * script and every process's lines removed.
     */
    public static function takenBeside(string $map): ChildLines
    {
        $children = ChildLines::none();

        foreach (self::filesIn(sprintf(self::WRITTEN, self::linesBeside($map))) as $file) {
            $children = self::readInto($children, (string) file_get_contents($file));
        }

        new self(sprintf('%s/%s', $map, self::DIRECTORY))->remove();

        return $children;
    }

    /**
     * A command whose PHP processes scan the ini file too, after those they
     * scan already, and whose processes that run tests name each test to the
     * processes it starts.
     */
    public function onto(Command $command): Command
    {
        if ($this->directory instanceof NotGiven) {
            return $command;
        }

        $told = $command->environment();
        $inherited = array_key_exists(MemoryCap::SCAN_DIR, $told)
            ? $told[MemoryCap::SCAN_DIR]
            : getenv(MemoryCap::SCAN_DIR);

        return $command->with([
            MemoryCap::SCAN_DIR => MemoryCap::scanning($inherited, $this->directory),
            GateVariable::ChildLines->value => self::linesIn($this->directory),
        ]);
    }

    /** Removes the ini file, the script and every process's lines, where any are there. */
    public function remove(): void
    {
        if ($this->directory instanceof NotGiven || ! is_dir($this->directory)) {
            return;
        }

        $this->emptied(self::linesIn($this->directory));
        $this->emptied($this->directory);
    }

    /** Removes a directory, with every file in it. */
    private function emptied(string $directory): void
    {
        foreach (self::filesIn(sprintf(self::EVERY, $directory)) as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        if (is_dir($directory)) {
            rmdir($directory);
        }
    }

    /**
     * The files a pattern matches; none where none does.
     *
     * @return list<string>
     */
    private static function filesIn(string $pattern): array
    {
        $files = glob($pattern);

        return is_array($files) ? $files : [];
    }

    /** The lines one process wrote, with these; none of its own where what it wrote is not whole. */
    private static function readInto(ChildLines $children, string $json): ChildLines
    {
        $read = Node::decode($json);
        $with = $children;

        try {
            $test = $read->field('test')->text();

            foreach ($read->field('lines')->entries() as $path => $lines) {
                $with = $with->ran($test, sprintf('%s', $path), ...$lines->integers());
            }
        } catch (NotInShape) {
            return $children;
        }

        return $with;
    }

    private static function linesIn(string $directory): string
    {
        return sprintf('%s/%s', $directory, self::LINES);
    }

    /** The script: the file PHP prepends already, then ChildRecording's file by path and its recording. */
    private static function script(string $lines, string $prepended, OwnArchive|NotGiven $archive): string
    {
        return sprintf(
            self::SCRIPTED,
            $prepended === '' ? '' : sprintf(self::PREPENDING, var_export($prepended, return: true)),
            $archive instanceof OwnArchive ? $archive->loadingWithAutoloader() : '',
            var_export(sprintf('%s/%s', __DIR__, self::RECORDING), return: true),
            ChildRecording::class,
            var_export($lines, return: true),
        );
    }
}
