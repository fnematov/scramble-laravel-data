<?php

namespace Fnematov\ScrambleLaravelData\Support\LaravelData;

use Fnematov\ScrambleLaravelData\Infer\Reflector\MethodReflector;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeFinder;
use ReflectionClass;
use ReflectionMethod;
use Spatie\LaravelData\Lazy;

/**
 * Which lazy properties a Data always sends, read from the factories in its own class: every `new self(...)` /
 * `new static(...)` / `new ClassName(...)` there. A property is always sent when every such construction passes it
 * a plain value or `Lazy::…()->defaultIncluded()`; `Lazy::when()`, a lazy without `defaultIncluded()` or any other
 * expression leaves it optional. A Data built nowhere in its own class reveals nothing.
 */
final class LazyDefaults
{
    /**
     * @return list<string>
     */
    public static function alwaysIncluded(string $className): array
    {
        if (! class_exists($className) || ! $constructor = (new ReflectionClass($className))->getConstructor()) {
            return [];
        }

        $parameters = array_map(fn (\ReflectionParameter $parameter) => $parameter->getName(), $constructor->getParameters());

        /** @var array<string, bool> $verdicts */
        $verdicts = [];

        foreach (self::constructions(new ReflectionClass($className)) as $construction) {
            foreach ($construction->getArgs() as $position => $arg) {
                $name = $arg->name?->toString() ?? $parameters[$position] ?? null;

                if ($name !== null) {
                    $verdicts[$name] = ($verdicts[$name] ?? true) && self::isAlwaysSent($arg->value);
                }
            }
        }

        return array_keys(array_filter($verdicts));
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

    private static function isAlwaysSent(Expr $value): bool
    {
        if (! self::lazyRoot($value)) {
            return ! $value instanceof Expr\Ternary && ! $value instanceof Expr\Match_;
        }

        return $value instanceof Expr\MethodCall
            && $value->name instanceof Node\Identifier
            && $value->name->toString() === 'defaultIncluded'
            && self::isTrueOrAbsent($value->getArgs()[0]->value ?? null);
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
