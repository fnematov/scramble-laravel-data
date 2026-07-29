<?php

namespace Fnematov\ScrambleLaravelData\Tests\Support\Type;

use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralIntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\RecursiveTemplateSolver;
use Fnematov\ScrambleLaravelData\Support\Type\StringType;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Fnematov\ScrambleLaravelData\Support\Type\Union;
use Illuminate\Support\Collection;

beforeEach(function () {
    $this->solver = new RecursiveTemplateSolver;
});

it('finds simplest type', function () {
    $foundType = $this->solver->solve(
        $t = new TemplateType('T'),
        new IntegerType,
        $t,
    );

    expect($foundType->toString())->toBe('int');
});

it('finds union type', function () {
    $foundType = $this->solver->solve(
        new Union([
            $t = new TemplateType('T'),
            new TemplateType('G'),
        ]),
        new Union([
            new IntegerType,
            new StringType,
        ]),
        $t,
    );

    expect($foundType->toString())->toBe('int|string');
});

it('finds generic type', function () {
    $foundType = $this->solver->solve(
        new Union([
            new Generic('A', [new IntegerType, $t = new TemplateType('T')]),
            new Generic(Collection::class, [new IntegerType, $t]),
        ]),
        new Generic(Collection::class, [new IntegerType, new IntegerType]),
        $t,
    );

    expect($foundType->toString())->toBe('int');
});

it('finds structural matching type with generics', function () {
    $foundType = $this->solver->solve(
        new Union([
            $t = new TemplateType('T'),
            new Generic(Collection::class, [new IntegerType, $t]),
        ]),
        new Generic(Collection::class, [new IntegerType, new IntegerType]),
        $t,
    );

    expect($foundType->toString())->toBe('int');
});

it('finds structural matching type with callables', function () {
    $foundType = $this->solver->solve(
        new Union([
            $t = new TemplateType('T'),
            new FunctionType('{}', [], $t),
        ]),
        new FunctionType('{}', [], new IntegerType),
        $t,
    );

    expect($foundType->toString())->toBe('int');
});

it('finds structural matching type with arrays and iterables', function () {
    $foundType = $this->solver->solve(
        new Generic('iterable', [new IntegerType, $t = new TemplateType('T')]),
        new ArrayType(new LiteralIntegerType(42)),
        $t,
    );

    expect($foundType->toString())->toBe('int(42)');
});
