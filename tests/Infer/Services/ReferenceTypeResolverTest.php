<?php

use Fnematov\ScrambleLaravelData\Infer\Analyzer\ClassAnalyzer;
use Fnematov\ScrambleLaravelData\Infer\Definition\FunctionLikeDefinition;
use Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders\FunctionLikeAstDefinitionBuilder;
use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Scope\Index;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Support\Type\AbstractType;
use Fnematov\ScrambleLaravelData\Support\Type\Contracts\LateResolvingType;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\CallableCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\StringType;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

beforeEach(function () {
    $this->index = app(Index::class);

    $this->classAnalyzer = new ClassAnalyzer($this->index);

    $this->resolver = new ReferenceTypeResolver($this->index);
});

/*
 * Late static binding
 */

/*
 * New calls
 */
it('infers new calls on parent class', function (string $method, string $expectedType) {
    $methodDef = $this->classAnalyzer
        ->analyze(\Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Foo::class)
        ->getMethodDefinition($method);
    expect($methodDef->type->getReturnType()->toString())->toBe($expectedType);
})->with([
    ['newSelfCall', 'Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Foo'],
    ['newStaticCall', 'Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Foo'],
]);

it('infers new calls on child class', function (string $method, string $expectedType) {
    $methodDef = $this->classAnalyzer
        ->analyze(\Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Bar::class)
        ->getMethodDefinition($method);
    expect($methodDef->type->getReturnType()->toString())->toBe($expectedType);
})->with([
    ['newSelfCall', 'Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Foo'],
    ['newStaticCall', 'Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Bar<string(foo)>'],
    ['newParentCall', 'Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Foo'],
]);

/*
 * Static method calls (should work the same for both static and non-static methods)
 */
it('infers static method calls on parent class', function (string $method, string $expectedType) {
    $methodDef = $this->classAnalyzer
        ->analyze(\Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Foo::class)
        ->getMethodDefinition($method);
    expect($methodDef->type->getReturnType()->toString())->toBe($expectedType);
})->with([
    ['selfMethodCall', 'string(foo)'],
    ['staticMethodCall', 'string(foo)'],
]);

it('infers static method calls on child class', function (string $method, string $expectedType) {
    $methodDef = $this->classAnalyzer
        ->analyze(\Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Bar::class)
        ->getMethodDefinition($method);
    expect($methodDef->type->getReturnType()->toString())->toBe($expectedType);
})->with([
    ['selfMethodCall', 'string(foo)'],
    ['staticMethodCall', 'string(bar)'],
    ['parentMethodCall', 'string(foo)'],
]);

it('infers static class fetch on parent', function (string $method, string $expectedType) {
    $methodDef = $this->classAnalyzer
        ->analyze(\Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Foo::class)
        ->getMethodDefinition($method);
    expect($methodDef->type->getReturnType()->toString())->toBe($expectedType);
})->with([
    ['staticClassFetch', 'class-string<Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Foo>'],
]);

it('infers static class fetch on child', function (string $method, string $expectedType) {
    $methodDef = $this->classAnalyzer
        ->analyze(\Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Bar::class)
        ->getMethodDefinition($method);
    expect($methodDef->type->getReturnType()->toString())->toBe($expectedType);
})->with([
    ['staticClassFetch', 'class-string<Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Bar>'],
]);

it('infers static class fetch on child when called from outside', function (string $method, string $expectedType) {
    $methodDef = $this->classAnalyzer
        ->analyze(CallRef_ReferenceTypeResolverTest::class)
        ->getMethodDefinition($method);
    expect($methodDef->type->getReturnType()->toString())->toBe($expectedType);
})->with([
    ['baz', 'class-string<Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Bar>'],
]);
class CallRef_ReferenceTypeResolverTest
{
    public static function baz()
    {
        return static::foo();
    }

    public static function foo()
    {
        return \Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Bar::staticClassFetch();
    }
}

it('complex static call and property fetch', function () {
    $type = getStatementType('Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses\Bar::wow()');

    expect($type->toString())->toBe('string(foo)');
});

/*
 * Static method calls
 */
it('infers static method call type', function () {
    $type = analyzeFile(<<<'EOD'
<?php
class Foo {
    public static function foo ($a) {
        return $a;
    }
}
EOD)->getExpressionType("Foo::foo('wow')");

    expect($type->toString())->toBe('string(wow)');
});

it('infers static method call type with named args', function () {
    $type = analyzeFile(<<<'EOD'
<?php
class Foo {
    public static function foo ($a) {
        return $a;
    }
}
EOD)->getExpressionType("Foo::foo(a: 'wow')");

    expect($type->toString())->toBe('string(wow)');
});

it('infers static method call type with named unpacked args', function () {
    $type = analyzeFile(<<<'EOD'
<?php
class Foo {
    public static function foo ($a) {
        return $a;
    }
}
EOD)->getExpressionType("Foo::foo(...['a' => 'wow'])");

    expect($type->toString())->toBe('string(wow)');
});

/*
 * Ability to override accepted by type and track annotated types
 */
it('allows overriding types accepted by another type', function () {
    $functionType = new FunctionType(
        'wow',
        returnType: $expectedReturnType = new class('sample') extends ObjectType
        {
            public function acceptedBy(Type $otherType): bool
            {
                return $otherType instanceof StringType;
            }
        },
    );
    $functionType->setAttribute(
        'annotatedReturnType',
        new StringType,
    );

    $def = new FunctionLikeDefinition($functionType);

    FunctionLikeAstDefinitionBuilder::resolveFunctionReturnReferences(
        new GlobalScope,
        $def,
    );

    expect($actualReturnType = $functionType->getReturnType())
        ->toBeInstanceOf(ObjectType::class)
        ->and($actualReturnType->name)
        ->toBe($expectedReturnType->name);
});

it('resolves only arguments with templates referenced in return type', function () {
    $templates = [$t = new TemplateType('T')];
    $fn = tap(new FunctionType(
        '_',
        arguments: ['foo' => $t],
        returnType: new LiteralStringType('wow'),
    ), fn ($f) => $f->templates = $templates);

    expect(ReferenceTypeResolver::getInstance()->resolve(
        new GlobalScope,
        new CallableCallReferenceType($fn, [
            new class extends AbstractType implements LateResolvingType
            {
                public function resolve(): Type
                {
                    throw new LogicException('should not happen');
                }

                public function isResolvable(): bool
                {
                    return true;
                }

                public function isSame(Type $type)
                {
                    return false;
                }

                public function toString(): string
                {
                    return '__test__';
                }
            },
        ]),
    )->toString())->toBe('string(wow)');
});

it('resolves spread in union type', function () {
    $def = analyzeFile(<<<'EOD'
<?php
class JsonResourceExtensionTest_SpreadInMatch
{
    public function toArray(Request $request)
    {
        return match (mt_rand(0, 1)) {
            0 => [
                ...$this->typeA(),
                'type' => 'a',
            ],
            1 => [
                ...$this->typeB(),
                'type' => 'b',
            ],
        };
    }

    private function typeA(): array
    {
        return ['id' => 1, 'name' => 'Type A'];
    }

    private function typeB(): array
    {
        return ['id' => 2, 'name' => 'Type B'];
    }
}
EOD)->getClassDefinition('JsonResourceExtensionTest_SpreadInMatch');

    expect($def->getMethod('toArray')->getReturnType()->toString())
        ->toBe('array{id: int(1), name: string(Type A), type: string(a)}|array{id: int(2), name: string(Type B), type: string(b)}');
});
