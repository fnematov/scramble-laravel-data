<?php

namespace Fnematov\ScrambleLaravelData\Support\LaravelData;

use Fnematov\ScrambleLaravelData\Infer\Reflector\MethodReflector;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeFinder;
use ReflectionClass;
use ReflectionMethod;
use Spatie\LaravelData\Attributes\AutoLazy;
use Spatie\LaravelData\Attributes\AutoWhenLoadedLazy;
use Spatie\LaravelData\Lazy;

/**
 * What kind of lazy each property of a Data is, read from the factories in its own class (every `new self(...)` /
 * `new static(...)` / `new ClassName(...)` there) and from `#[AutoLazy]`-family attributes:
 *
 * - `included` — `Lazy::…()->defaultIncluded()`, or a plain value: always sent;
 * - `default` — `Lazy::create()` / `closure()` / `inertia()`, or a plain value under `#[AutoLazy]`: sent only when
 *   included;
 * - `conditional` — `Lazy::when()` / `whenLoaded()`, or a plain value under `#[AutoWhenLoadedLazy]`: sent when its
 *   condition holds;
 * - `unknown` — anything else (a ternary, `defaultIncluded($condition)`).
 *
 * A property gets a kind only when every construction agrees; a Data built nowhere in its own class is read from
 * its attributes alone.
 */
final class LazyDefaults
{
    private const DEFAULT_FACTORIES = ['create', 'closure', 'inertia'];

    private const CONDITIONAL_FACTORIES = ['when', 'whenLoaded'];

    /**
     * @return list<string>
     */
    public static function alwaysIncluded(string $className): array
    {
        return array_keys(array_filter(self::kinds($className), fn (string $kind) => $kind === 'included'));
    }

    /**
     * The lazy properties sent only when included.
     *
     * @return list<string>
     */
    public static function defaultLazy(string $className): array
    {
        return array_keys(array_filter(self::kinds($className), fn (string $kind) => $kind === 'default'));
    }

    /**
     * @return array<string, 'included'|'default'|'conditional'|'unknown'>
     */
    private static function kinds(string $className): array
    {
        if (! class_exists($className) || ! $constructor = (new ReflectionClass($className))->getConstructor()) {
            return [];
        }

        $class = new ReflectionClass($className);
        $parameters = array_map(fn (\ReflectionParameter $parameter) => $parameter->getName(), $constructor->getParameters());
        $auto = [];

        foreach ($parameters as $name) {
            if ($kind = self::autoKind($class, $name)) {
                $auto[$name] = $kind;
            }
        }

        /** @var array<string, 'included'|'default'|'conditional'|'unknown'> $kinds */
        $kinds = [];

        foreach (self::constructions($class) as $construction) {
            foreach ($construction->getArgs() as $position => $arg) {
                $name = $arg->name?->toString() ?? $parameters[$position] ?? null;

                if ($name === null) {
                    continue;
                }

                $kind = self::kind($arg->value, $auto[$name] ?? null);
                $kinds[$name] = isset($kinds[$name]) && $kinds[$name] !== $kind ? 'unknown' : $kind;
            }
        }

        return $kinds + $auto;
    }

    /**
     * @param  ReflectionClass<object>  $class
     * @return 'default'|'conditional'|null
     */
    private static function autoKind(ReflectionClass $class, string $property): ?string
    {
        $attributes = $class->hasProperty($property)
            ? $class->getProperty($property)->getAttributes(AutoLazy::class, \ReflectionAttribute::IS_INSTANCEOF)
            : [];

        $attribute = $attributes[0] ?? $class->getAttributes(AutoLazy::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;

        return match (true) {
            $attribute === null => null,
            is_a($attribute->getName(), AutoWhenLoadedLazy::class, true) => 'conditional',
            default => 'default',
        };
    }

    /**
     * @param  'default'|'conditional'|null  $auto
     * @return 'included'|'default'|'conditional'|'unknown'
     */
    private static function kind(Expr $value, ?string $auto): string
    {
        $root = self::lazyRoot($value);

        if (! $root) {
            return match (true) {
                $value instanceof Expr\Ternary, $value instanceof Expr\Match_ => 'unknown',
                default => $auto ?? 'included',
            };
        }

        if ($value instanceof Expr\MethodCall && $value->name instanceof Node\Identifier && $value->name->toString() === 'defaultIncluded') {
            return self::isTrueOrAbsent($value->getArgs()[0]->value ?? null) ? 'included' : 'unknown';
        }

        $factory = $root->name instanceof Node\Identifier ? $root->name->toString() : '';

        return match (true) {
            in_array($factory, self::DEFAULT_FACTORIES, true) => 'default',
            in_array($factory, self::CONDITIONAL_FACTORIES, true) => 'conditional',
            default => 'unknown',
        };
    }

    /**
     * @param  ReflectionClass<object>  $class
     * @return list<Expr\New_>
     */
    private static function constructions(ReflectionClass $class): array
    {
        $className = $class->getName();
        $constructions = [];

        foreach ($class->getMethods() as $method) {
            if ($method->getDeclaringClass()->getName() !== $className || $method->isAbstract() || $method->getName() === '__construct') {
                continue;
            }

            foreach (self::methodNews($className, $method) as $new) {
                $created = $new->class instanceof Node\Name ? $new->class->toString() : null;

                if (in_array($created, ['self', 'static', $className], true)) {
                    $constructions[] = $new;
                }
            }
        }

        return $constructions;
    }

    /**
     * @return list<Expr\New_>
     */
    private static function methodNews(string $className, ReflectionMethod $method): array
    {
        try {
            $node = MethodReflector::make($className, $method->getName())->getAstNode();
        } catch (\Throwable) {
            return [];
        }

        /** @var list<Expr\New_> */
        return $node ? (new NodeFinder)->findInstanceOf($node, Expr\New_::class) : [];
    }

    /**
     * The `Lazy::…()` call an expression starts from, through any method calls on it.
     */
    private static function lazyRoot(Expr $value): ?Expr\StaticCall
    {
        while ($value instanceof Expr\MethodCall) {
            $value = $value->var;
        }

        return $value instanceof Expr\StaticCall
            && $value->class instanceof Node\Name
            && is_a($value->class->toString(), Lazy::class, true)
            ? $value
            : null;
    }

    private static function isTrueOrAbsent(?Expr $argument): bool
    {
        return $argument === null
            || ($argument instanceof Expr\ConstFetch && strtolower($argument->name->toString()) === 'true');
    }
}
