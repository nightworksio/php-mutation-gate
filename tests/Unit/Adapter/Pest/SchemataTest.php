<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Pest\Bridged;
use NightWorksIO\MutationGate\Adapter\Pest\GateVariable;
use NightWorksIO\MutationGate\Adapter\Pest\SchemaSwitch;
use NightWorksIO\MutationGate\Adapter\Pest\Schemata;
use NightWorksIO\MutationGate\Adapter\Pest\ServedClasses;
use NightWorksIO\MutationGate\Core\Format\Node as Decoded;
use NightWorksIO\MutationGate\Tests\Fakes\PinnedPestMutatorFake;
use NightWorksIO\MutationGate\Tests\Support\Environment;
use NightWorksIO\MutationGate\Tests\Support\GateEnvironment;
use NightWorksIO\MutationGate\Tests\Support\Mutations;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\ServedBox;
use Pest\Mutate\Mutation;
use Pest\Mutate\Support\MutatorMap;
use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\Minus;
use PhpParser\Node\Expr\BinaryOp\Mul;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitor\ParentConnectingVisitor;
use PhpParser\ParserFactory;
use Symfony\Component\Finder\SplFileInfo;

beforeEach(function (): void {
    GateEnvironment::clear();

    foreach (new ReflectionClass(Schemata::class)->getProperties(ReflectionProperty::IS_STATIC) as $property) {
        $property->setValue(null, $property->getDefaultValue());
    }
});

afterEach(function (): void {
    GateEnvironment::restore();
    Scratch::sweep();
});

/**
 * The first node of a class in code, read as Pest's generator reads it.
 *
 * @template T of Node
 *
 * @param  class-string<T> $class
 * @return T
 */
function generatedNode(string $code, string $class): Node
{
    $statements = new ParserFactory()->createForNewestSupportedVersion()->parse($code) ?? [];
    new NodeTraverser(new NameResolver(null, ['replaceNodes' => false]), new ParentConnectingVisitor())->traverse($statements);
    $found = new NodeFinder()->findFirstInstanceOf($statements, $class);

    return $found instanceof $class ? $found : throw new LogicException(sprintf('No %s in the code.', $class));
}

it('writes a file\'s schema beside the folder of copies once its mutants are made, and tells each switched mutant its schema and id', function (): void {
    $root = Scratch::directory();
    $code = "<?php\n\nreturn 1 + 2;\n";
    $plus = generatedNode($code, Plus::class);
    $first = Mutations::mutation('/p/src/Money.php', 'first', 3);
    $second = Mutations::mutation('/p/src/Money.php', 'second', 3);

    Schemata::sited($first, $plus, new Minus($plus->left, $plus->right));
    Schemata::sited($second, $plus, replacement: false);
    Schemata::written('', $code, sprintf('%s/mutations', $root));
    $told = Schemata::variablesOf($first);
    $schema = $told[GateVariable::Schema->value];

    expect($told)->toBe([GateVariable::Schema->value => $schema, GateVariable::SchemaOn->value => '1'])
        ->and(dirname($schema))->toBe(sprintf('%s/mutations/../schemata', $root))
        ->and(file_get_contents($schema))->toContain('? (1 - 2) : (1 + 2)')
        ->and(Schemata::variablesOf($second))->toBe([])
        ->and(Schemata::variablesOf(Mutations::mutation('/p/src/Tax.php', 'other', 3)))->toBe([]);
});

it('keeps the schemata of the files it is asked for, and the switches of their mutants, as another process takes them on', function (): void {
    $root = Scratch::directory();
    $code = "<?php\n\nreturn 1 + 2;\n";
    $plus = generatedNode($code, Plus::class);
    Scratch::write($root, 'src/Money.php', $code);
    Scratch::write($root, 'src/Tax.php', $code);
    $files = [strval(realpath(sprintf('%s/src/Money.php', $root))), strval(realpath(sprintf('%s/src/Tax.php', $root)))];
    $money = Mutations::mutation($files[0], 'money', 3);
    $tax = Mutations::mutation($files[1], 'tax', 3);
    Schemata::sited($money, $plus, new Minus($plus->left, $plus->right));
    Schemata::written($files[0], $code, sprintf('%s/mutations', $root));
    Schemata::sited($tax, $plus, new Minus($plus->left, $plus->right));
    Schemata::written($files[1], $code, sprintf('%s/mutations', $root));
    $told = Schemata::variablesOf($money);
    $kept = Schemata::keptOf([$files[0]])->printed();

    foreach (new ReflectionClass(Schemata::class)->getProperties(ReflectionProperty::IS_STATIC) as $property) {
        $property->setValue(null, $property->getDefaultValue());
    }

    Schemata::taking(Decoded::decode($kept));

    expect($told)->not->toBe([])
        ->and(Schemata::variablesOf($money))->toBe($told)
        ->and(Schemata::variablesOf($tax))->toBe([]);
});

it('writes the schemata of two files beside a folder of copies not made yet, in a directory not made yet either', function (): void {
    $root = Scratch::directory();
    $code = "<?php\n\nreturn 1 + 2;\n";
    $plus = generatedNode($code, Plus::class);
    $schemata = [];

    foreach (['Money', 'Tax'] as $name) {
        Scratch::write($root, sprintf('src/%s.php', $name), $code);
        $file = strval(realpath(sprintf('%s/src/%s.php', $root, $name)));
        $mutant = Mutations::mutation($file, $name, 3);
        Schemata::sited($mutant, $plus, new Minus($plus->left, $plus->right));
        Schemata::written($file, $code, sprintf('%s/temporary/mutations', $root));
        $schemata[] = Schemata::variablesOf($mutant)[GateVariable::Schema->value];
    }

    expect(is_dir(sprintf('%s/temporary/mutations', $root)))->toBeTrue()
        ->and(array_map(static fn(string $schema): string|false => file_get_contents($schema), $schemata))
        ->each->toContain('? (1 - 2) : (1 + 2)');
});

it('writes nothing for a file whose mutants no schema can switch, and forgets a file\'s mutants once written', function (): void {
    $root = Scratch::directory();
    $code = "<?php\n\nclass A { public function f() {} }\n";
    $mutation = Mutations::mutation('/p/src/A.php', 'method', 3);

    Schemata::sited($mutation, generatedNode($code, ClassMethod::class), replacement: false);
    Schemata::written('/p/src/A.php', $code, sprintf('%s/mutations', $root));
    Schemata::written('/p/src/A.php', $code, sprintf('%s/mutations', $root));

    expect(is_dir(sprintf('%s/schemata', $root)))->toBeFalse()
        ->and(Schemata::variablesOf($mutation))->toBe([]);
});

it('asks for schemata only where the gate says so', function (): void {
    $off = Schemata::areOn();
    putenv(sprintf('%s=1', GateVariable::Schemata->value));

    expect([$off, Schemata::areOn()])->toBe([false, true]);
});

it('tells a mutant whose mutator is pinned by source no schema, so its run reads the copy its test reads', function (): void {
    $root = Scratch::directory();
    $code = "<?php\n\nreturn 1 + 2;\n";
    $plus = generatedNode($code, Plus::class);
    $pinned = new Mutation(new SplFileInfo('/p/src/Pinned.php', '', ''), 'pinned', PinnedPestMutatorFake::class, 3, 3, '', '/nowhere');
    $plain = Mutations::mutation('/p/src/Pinned.php', 'plain', 3);

    try {
        Bridged::register(PinnedPestMutatorFake::class, 'fake/Pinned', [], pinnedBySource: true);
        Schemata::sited($pinned, $plus, new Minus($plus->left, $plus->right));
        Schemata::sited($plain, $plus, new Minus($plus->left, $plus->right));
        Schemata::written('', $code, sprintf('%s/mutations', $root));

        expect(Schemata::variablesOf($pinned))->toBe([])
            ->and(Schemata::variablesOf($plain))->toHaveKey(GateVariable::Schema->value);
    } finally {
        MutatorMap::$map = null;
    }
});

it('leaves each file\'s schema in a warm directory, which a worker serves in the file\'s place, and a child of it is served nothing more', function (): void {
    $box = ServedBox::registered(body: 'public static function size(): int { return 1 + 1; }');
    $root = dirname($box->file, 2);
    $code = (string) file_get_contents($box->file);
    $plus = generatedNode($code, Plus::class);
    $mutation = Mutations::mutation($box->file, 'box', 7);
    $warm = sprintf('%s/warm', $root);
    mkdir($warm);

    try {
        Schemata::sited($mutation, $plus, new Minus($plus->left, $plus->right));
        Schemata::written($box->file, $code, sprintf('%s/mutations', $root));
        $schema = Schemata::variablesOf($mutation)[GateVariable::Schema->value];
        Schemata::leftIn($warm);
        $left = json_decode((string) file_get_contents(sprintf('%s/schemata.json', $warm)), associative: true);
        Schemata::servedIn($warm);
        $served = SchemaSwitch::inForce($box->file, $box->copy, $schema, '1');
        $mutated = $box->called('size');
        SchemaSwitch::off(basename($schema, '.php'));

        expect($left)->toHaveKey($box->file, $schema)
            ->and(ServedClasses::serves($box->file, $schema))->toBeTrue()
            ->and($served)->toBe('')
            ->and([$mutated, $box->called('size')])->toBe(['0', '2']);
    } finally {
        ServedClasses::forget($box->file);
        $box->loader->unregister();
    }
});

it('serves nothing from a warm directory that names no schema, or names them in a shape it cannot read', function (string $left): void {
    $warm = Scratch::directory();
    file_put_contents(sprintf('%s/schemata.json', $warm), $left);

    Schemata::servedIn($warm);
    Schemata::servedIn(sprintf('%s/none', $warm));

    expect(ServedClasses::inPlaceOf(sprintf('%s/Box.php', $warm)))->toBe(sprintf('%s/Box.php', $warm));
})->with([
    'no schema' => ['{}'],
    'a schema by a list' => ['["x"]'],
    'a schema that is no text' => ['{"/p/Box.php": 1}'],
]);

it('numbers the mutants of a file it switches from one, in the order Pest made them, and from one again once the file is written', function (): void {
    $root = Scratch::directory();
    $code = "<?php\n\nreturn 1 + 2;\n";
    $plus = generatedNode($code, Plus::class);
    $first = Mutations::mutation('/p/src/Money.php', 'first', 3);
    $second = Mutations::mutation('/p/src/Money.php', 'second', 3);
    $later = Mutations::mutation('/p/src/Money.php', 'later', 3);
    $on = static fn(Mutation $mutation): string => Schemata::variablesOf($mutation)[GateVariable::SchemaOn->value] ?? '';
    mkdir(sprintf('%s/mutations', $root));

    Schemata::sited($first, $plus, new Minus($plus->left, $plus->right));
    Schemata::sited($second, $plus, new Mul($plus->left, $plus->right));
    Schemata::written('', $code, sprintf('%s/mutations', $root));
    Schemata::sited($later, $plus, new Minus($plus->left, $plus->right));
    Schemata::written('', $code, sprintf('%s/mutations', $root));

    expect([$on($first), $on($second), $on($later)])->toBe(['1', '2', '1']);
});

it('switches a mutant on in its own file\'s schema alone, though another file\'s mutant has its id', function (): void {
    $root = Scratch::directory();
    mkdir(sprintf('%s/mutations', $root));
    $code = "<?php\n\nreturn 1 + 2;\n";
    $schemata = [];

    foreach (['Money', 'Tax'] as $name) {
        $file = sprintf('%s/%s.php', $root, $name);
        file_put_contents($file, $code);
        $plus = generatedNode($code, Plus::class);
        $mutation = Mutations::mutation($file, $name, 3);
        Schemata::sited($mutation, $plus, new Minus($plus->left, $plus->right));
        Schemata::written((string) realpath($file), $code, sprintf('%s/mutations', $root));
        $schemata[] = Schemata::variablesOf($mutation);
    }

    [$money, $tax] = array_map(static fn(array $told): string => $told[GateVariable::Schema->value] ?? '', $schemata);
    SchemaSwitch::on(basename($money, '.php'), 1);

    try {
        $returned = [include $money, include $tax];
    } finally {
        SchemaSwitch::off(basename($money, '.php'));
    }

    expect(array_map(static fn(array $told): string => $told[GateVariable::SchemaOn->value] ?? '', $schemata))->toBe(['1', '1'])
        ->and($returned)->toBe([-1, 3]);
});

it('makes its mutants with no schema asked for, and restores what the run asked, or that it asked nothing', function (string $asked): void {
    $variable = GateVariable::Schemata->value;
    $seen = Environment::during([$variable => $asked === '' ? null : $asked], static function () use ($variable): ArrayObject {
        $seen = new ArrayObject();
        Schemata::off(static function () use ($seen, $variable): array {
            $seen->append(getenv($variable));

            return [];
        });
        $seen->append(getenv($variable));

        return $seen;
    });

    expect($seen->getArrayCopy())->toBe(['0', $asked === '' ? false : $asked]);
})->with([
    'schemata asked for' => ['1'],
    'nothing asked' => [''],
]);

it('puts each switch behind its guard only where the gate says to guard them', function (string|false $told, bool $guarded): void {
    $root = Scratch::directory();
    $code = "<?php\n\nreturn 1 + 2;\n";
    $plus = generatedNode($code, Plus::class);
    $mutation = Mutations::mutation('/p/src/Money.php', 'first', 3);
    putenv($told === false ? GateVariable::SwitchGuard->value : sprintf('%s=%s', GateVariable::SwitchGuard->value, $told));

    Schemata::sited($mutation, $plus, new Minus($plus->left, $plus->right));
    Schemata::written('', $code, sprintf('%s/mutations', $root));
    $schema = (string) file_get_contents(Schemata::variablesOf($mutation)[GateVariable::Schema->value]);

    expect(str_contains($schema, '::$live['))->toBe($guarded)
        ->and($schema)->toContain('? (1 - 2) : (1 + 2)');
})->with([
    'told to' => ['1', true],
    'told not to' => ['0', false],
    'told nothing' => [false, false],
]);
