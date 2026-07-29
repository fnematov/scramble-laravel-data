<?php

namespace Fnematov\ScrambleLaravelData\Tests\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use Fnematov\ScrambleLaravelData\Tests\Files\SamplePostModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

describe('length aware paginator annotations (introduced in 11.15.0)', function () {
    it('handles through', function () {
        $paginatorType = new Generic(LengthAwarePaginator::class, [
            new IntegerType,
            new ObjectType(Model::class),
        ]);

        $typeAfterThrough = ReferenceTypeResolver::getInstance()
            ->resolve(
                new GlobalScope,
                new MethodCallReferenceType($paginatorType, 'through', [
                    new FunctionType('{}', [], new ObjectType(SamplePostModel::class)),
                ]),
            );

        expect($typeAfterThrough->toString())->toBe(LengthAwarePaginator::class.'<int, '.SamplePostModel::class.'>');
    });
})->skip(fn () => ! version_compare(app()->version(), '11.15.0', '>='));
