<?php

namespace Fnematov\ScrambleLaravelData\Tests\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralBooleanType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Fnematov\ScrambleLaravelData\Tests\Files\SamplePostModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Typed `when` was added in 9.x, so no need to skip test.
 */
it('supports when', function () {
    $builderType = new Generic(Builder::class, [
        new ObjectType(SamplePostModel::class),
    ]);

    $typeAfterWhen = ReferenceTypeResolver::getInstance()
        ->resolve(
            new GlobalScope,
            (new MethodCallReferenceType($builderType, 'when', [
                new FunctionType('{}', [], new LiteralBooleanType(true)),
                (function () {
                    $t = new TemplateType('TQ');
                    $fnType = new FunctionType('{}', [
                        'a' => $t,
                    ], $t);
                    $fnType->templates = [$t];

                    return $fnType;
                })(),
            ])),
        );

    expect($typeAfterWhen->toString())->toBe(Builder::class.'<'.SamplePostModel::class.'>');
});
