<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Coverage;

use function implode;
use function in_array;
use function is_string;

use NightWorksIO\MutationGate\Core\CannotJudge;
use NightWorksIO\MutationGate\Core\NotGiven;

use function preg_match;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function unserialize;

/**
 * php-code-coverage's PHP report read as data, in each serialization format
 * the releases the gate supports write. The text its serializer returns is
 * unserialized with no class allowed, so nothing in it runs, and a report one
 * release of php-code-coverage wrote reads the same under the gate's own,
 * whichever that is. It refuses what php-code-coverage's reader refuses, and
 * reads the coverage data's lines and tests as that data's own methods answer
 * them.
 *
 * @internal
 */
final readonly class SerializedReport
{
    /** The serialization formats php-code-coverage writes: 3 from 14.3, 4 from 14.4 and 5 from 14.6. */
    public const array FORMATS = [3, 4, 5];

    /** The report as php-code-coverage's serializer writes it: its format, and the text it returns. */
    private const string WRITTEN = '/\A
        <\?php\x20\/\/\x20phpunit\/php-code-coverage\x20serialization\x20format\x20(\d+) \R
        return\x20\\\\unserialize\( <<<\'END_OF_COVERAGE_SERIALIZATION\' \R
        (.*) \R
        END_OF_COVERAGE_SERIALIZATION \R
        \); \s* \z/xs';

    private const string NOT_WRITTEN = 'it is not the PHP php-code-coverage writes';

    private const string OTHER_FORMAT = 'it is in serialization format %d, and the gate reads formats %s';

    private const string NOT_READ = 'its text is not one serialized value';

    private const string NOT_VALID = "it holds no valid '%s'";

    /** @param array<string, float> $times each test's seconds, by its id */
    private function __construct(private string $basePath, private SerializedCoverage $data, private array $times)
    {
    }

    /** The report a file's text holds, or why it is not one the gate reads. */
    public static function read(string $file, string $text): self|CannotJudge
    {
        if (preg_match(self::WRITTEN, $text, $written) !== 1) {
            return PhpReport::unreadableAt($file, self::NOT_WRITTEN);
        }

        $format = (int) $written[1];

        if (! in_array($format, self::FORMATS, strict: true)) {
            return PhpReport::unreadableAt(
                $file,
                sprintf(self::OTHER_FORMAT, $format, implode(', ', self::FORMATS)),
            );
        }

        $read = self::unserialized($written[2]);

        return $read === false ? PhpReport::unreadableAt($file, self::NOT_READ) : self::valid($file, $read);
    }

    /** The path the files' names are under. */
    public function basePath(): string
    {
        return $this->basePath;
    }

    /** @return array<int, string> each test's id, by its index, as the coverage data's testIds() answers them */
    public function testIds(): array
    {
        return $this->data->ids();
    }

    /** @return array<array-key, array<int, array<int, int>|null>> each file's lines, as lineCoverage() answers them */
    public function lineCoverage(): array
    {
        return $this->data->lines();
    }

    /** @return array<string, float> each test's seconds, by its id */
    public function times(): array
    {
        return $this->times;
    }

    /** The value a serialized text holds; false where it holds none, which PHP also raises as a warning, not raised. */
    private static function unserialized(string $text): mixed
    {
        set_error_handler(static fn(): bool => true, E_WARNING | E_NOTICE);

        try {
            return unserialize($text, ['allowed_classes' => false]);
        } finally {
            restore_error_handler();
        }
    }

    private static function valid(string $file, mixed $read): self|CannotJudge
    {
        $base = ReportMembers::of($read, ReportKey::BasePath);
        $data = SerializedCoverage::of(ReportMembers::of($read, ReportKey::CodeCoverage));
        $times = ReportTimes::of(ReportMembers::of($read, ReportKey::TestResults));
        $built = ReportBuild::isValid(ReportMembers::of($read, ReportKey::BuildInformation));

        return match (true) {
            ! $built => self::invalid($file, ReportKey::BuildInformation),
            ! is_string($base) => self::invalid($file, ReportKey::BasePath),
            $data instanceof NotGiven => self::invalid($file, ReportKey::CodeCoverage),
            $times instanceof NotGiven => self::invalid($file, ReportKey::TestResults),
            default => new self($base, $data, $times),
        };
    }

    private static function invalid(string $file, ReportKey $key): CannotJudge
    {
        return PhpReport::unreadableAt($file, sprintf(self::NOT_VALID, $key->value));
    }
}
