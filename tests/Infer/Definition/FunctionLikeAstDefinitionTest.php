<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\Definition;

use Fnematov\ScrambleLaravelData\Infer\Reflector\MethodReflector;
use Fnematov\ScrambleLaravelData\Tests\TestUtils;

test('prefers return declaration type if inferred is not compatible', function () {
    $def = TestUtils::buildAstFunctionDefinition(
        MethodReflector::make(Foo_FunctionLikeAstDefinitionTest::class, 'foo'),
    );

    expect($def->getReturnType()->toString())->toBe('int');
});

test('prefers return phpdoc type if inferred is not compatible', function () {
    $def = TestUtils::buildAstFunctionDefinition(
        MethodReflector::make(Foo_FunctionLikeAstDefinitionTest::class, 'bar'),
    );

    expect($def->getReturnType()->toString())->toBe('int');
});

test('prefers scramble-return type even if inferred is concrete', function () {
    $def = TestUtils::buildAstFunctionDefinition(
        MethodReflector::make(Foo_FunctionLikeAstDefinitionTest::class, 'baz'),
    );

    expect($def->getReturnType()->toString())->toBe('int');
});

class Foo_FunctionLikeAstDefinitionTest
{
    public function foo(): int
    {
        return unk();
    }

    /**
     * @return int
     */
    public function bar()
    {
        return unk();
    }

    /**
     * @scramble-return int
     */
    public function baz()
    {
        return 42;
    }
}
