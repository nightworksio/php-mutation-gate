<?php

declare(strict_types=1);

namespace NightWorksIO\MutationGate\Core\Config;

use function array_map;

use NightWorksIO\MutationGate\Core\File\Path;
use NightWorksIO\MutationGate\Core\Format\Json;
use NightWorksIO\MutationGate\Core\Format\Member;
use NightWorksIO\MutationGate\Core\Runner\Uncovered;
use NightWorksIO\MutationGate\Core\Score\Floor;
use NightWorksIO\MutationGate\Core\Score\Undeclared;

use function sprintf;

/**
 * What decides a score and the floor it is held to (ADR-0003): `trees`,
 * `newCode`, `security`, `uncovered`, `baseline`, and `owners`, the floor of
 * each owner CODEOWNERS names that has one and whether the comment mentions
 * them (ADR-0022).
 */
final readonly class Floors implements Part
{
    private const string BASELINE = 'mutation-gate.baseline.json';

    /** @param Listed<DeclaredTree>|Absent $trees */
    private function __construct(
        private Listed|Absent $trees,
        private Floor|Absent $newCode,
        private bool|Absent $newCodeAlone,
        private Floor|Absent $security,
        private Uncovered|Absent $uncovered,
        private Path|Absent $baseline,
        private Improvement|Absent $improvement,
        private OwnerSettings $owners,
    ) {
    }

    /** @param Listed<DeclaredTree>|Absent $trees */
    public static function of(
        Listed|Absent $trees = new Absent(),
        Floor|Absent $newCode = new Absent(),
        Floor|Absent $security = new Absent(),
        Uncovered|Absent $uncovered = new Absent(),
        Path|Absent $baseline = new Absent(),
        Improvement|Absent $improvement = new Absent(),
        OwnerSettings|Absent $owners = new Absent(),
        bool|Absent $newCodeAlone = new Absent(),
    ): self {
        return new self(
            $trees,
            $newCode,
            $newCodeAlone,
            $security,
            $uncovered,
            $baseline,
            $improvement,
            $owners instanceof OwnerSettings ? $owners : OwnerSettings::of(),
        );
    }

    public static function none(): self
    {
        return self::of();
    }

    public static function standard(): self
    {
        $none = self::none();

        return self::of(
            newCode: $none->newCode(),
            uncovered: $none->uncovered(),
            baseline: $none->baseline(),
            improvement: $none->improvement(),
            owners: $none->owners()->standard(),
        );
    }

    public function over(Part $later): self
    {
        return $later instanceof self
            ? new self(
                Absent::laid($this->trees, $later->trees),
                Absent::laid($this->newCode, $later->newCode),
                Absent::laid($this->newCodeAlone, $later->newCodeAlone),
                Absent::laid($this->security, $later->security),
                Absent::laid($this->uncovered, $later->uncovered),
                Absent::laid($this->baseline, $later->baseline),
                Absent::laid($this->improvement, $later->improvement),
                $this->owners->over($later->owners),
            )
            : $this;
    }

    /** @return Listed<DeclaredTree>|Absent the trees the config declares, or none, when the tree source finds them */
    public function trees(): Listed|Absent
    {
        return $this->trees;
    }

    /** `newCode.floor` */
    public function newCode(): Floor
    {
        return $this->newCode instanceof Floor ? $this->newCode : Floor::whole();
    }

    /**
     * `newCode.alone`: whether a pull request and a merge group are held to their new code alone, each tree
     * shown against its floor without failing the run (ADR-0337); never by default.
     */
    public function holdsNewCodeAlone(): bool
    {
        return $this->newCodeAlone === true;
    }

    /** `security.floor`, which declares none by default (ADR-0021) */
    public function security(): Floor|Undeclared
    {
        return $this->security instanceof Floor ? $this->security : Undeclared::floor();
    }

    public function uncovered(): Uncovered
    {
        return $this->uncovered instanceof Uncovered ? $this->uncovered : Uncovered::Count;
    }

    /** `baseline.path` */
    public function baseline(): Path
    {
        return $this->baseline instanceof Path ? $this->baseline : Path::of(self::BASELINE);
    }

    /** `baseline.improvement` */
    public function improvement(): Improvement
    {
        return $this->improvement instanceof Improvement ? $this->improvement : Improvement::Require;
    }

    /** `owners`: each owner's floor, and whether the comment mentions owners */
    public function owners(): OwnerSettings
    {
        return $this->owners;
    }

    public function written(PathOrigin $origin): Json
    {
        $trees = $this->trees instanceof Listed ? Json::items(...array_map(
            static fn(DeclaredTree $tree): Json => $tree->written($origin),
            [...$this->trees],
        )) : $this->trees;

        return Json::object(
            Member::of('trees', $trees),
            Member::unlessEmpty(
                'newCode',
                Json::object(
                    Member::of('floor', $this->newCode instanceof Floor ? $this->newCode->written() : $this->newCode),
                    Member::of('alone', $this->newCodeAlone),
                ),
            ),
            Member::unlessEmpty(
                'security',
                Json::object(
                    Member::of(
                        'floor',
                        $this->security instanceof Floor ? $this->security->written() : $this->security,
                    ),
                ),
            ),
            Member::of(
                'uncovered',
                $this->uncovered instanceof Uncovered ? $this->uncovered->value : $this->uncovered,
            ),
            Member::unlessEmpty(
                'baseline',
                Json::object(
                    Member::of(
                        'path',
                        $this->baseline instanceof Path ? $origin->written($this->baseline) : $this->baseline,
                    ),
                    Member::of(
                        'improvement',
                        $this->improvement instanceof Improvement ? $this->improvement->value : $this->improvement,
                    ),
                ),
            ),
            $this->owners->written(),
        );
    }

    public function php(PathOrigin $origin): PhpCalls
    {
        $calls = $this->trees instanceof Listed
            ? PhpCalls::onGate(
                GateMethod::Trees,
                ...array_map(
                    static fn(DeclaredTree $tree): string => $tree->php($origin),
                    [...$this->trees],
                ),
            )
            : PhpCalls::none();
        $calls = $this->newCode instanceof Floor
            ? $calls->and(
                PhpCalls::onGate(
                    GateMethod::NewCode,
                    sprintf('Floor::of(%s)', PhpCalls::literal($this->newCode->written())),
                ),
            )
            : $calls;
        $calls = $this->security instanceof Floor
            ? $calls->and(
                PhpCalls::onGate(
                    GateMethod::Security,
                    sprintf('Floor::of(%s)', PhpCalls::literal($this->security->written())),
                ),
            )
            : $calls;

        return $calls->and(PhpCalls::inWith(...$this->settings($origin)))->and($this->owners->php());
    }

    /** @return list<string> the settings `with()` takes for what this part sets */
    private function settings(PathOrigin $origin): array
    {
        $uncovered = $this->uncovered instanceof Uncovered ? [match ($this->uncovered) {
            Uncovered::Count => 'Uncovered::counted()',
            Uncovered::Exclude => 'Uncovered::excluded()',
        }] : [];
        $baseline = $this->baseline instanceof Path
            ? [sprintf('Baseline::at(%s)', PhpCalls::literal($origin->written($this->baseline)))]
            : [];
        $improvement = $this->improvement instanceof Improvement ? [match ($this->improvement) {
            Improvement::Require => 'Baseline::requiringImprovement()',
            Improvement::Report => 'Baseline::reportingImprovement()',
        }] : [];

        $alone = match ($this->newCodeAlone) {
            true => ['NewCode::heldAlone()'],
            false => ['NewCode::heldWithTheTrees()'],
            default => [],
        };

        return [...$uncovered, ...$baseline, ...$improvement, ...$alone];
    }
}
