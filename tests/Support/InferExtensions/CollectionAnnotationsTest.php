<?php

namespace Fnematov\ScrambleLaravelData\Tests\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Scope\ScopeContext;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\SelfType;
use Fnematov\ScrambleLaravelData\Tests\Files\SamplePostModel;
use Illuminate\Support\Collection;

it('supports this in map', function () {
    $collectionType = new Generic(Collection::class, [
        new IntegerType,
        new ObjectType(SamplePostModel::class),
    ]);

    $typeAfterMap = ReferenceTypeResolver::getInstance()
        ->resolve(
            tap(new GlobalScope, function (GlobalScope $s) {
                $s->context = new ScopeContext(
                    classDefinition: app(Infer::class)->analyzeClass(SamplePostModel::class),
                    functionDefinition: null,
                );
            }),
            (new MethodCallReferenceType($collectionType, 'map', [
                new FunctionType('{}', [], new SelfType(SamplePostModel::class)),
            ])),
        );

    expect($typeAfterMap->toString())->toBe(Collection::class.'<int, self>');
});

it('lexical this through collection map doesnt lose generic template args on self', function () {
    $type = analyzeFile(<<<'PHP'
<?php
use Illuminate\Support\Collection;

class Bar {
    public int $prop;
    public function __construct(int $p) {
        $this->prop = $p;
    }

    /** @return Collection<int, Bar> */
    public function related(): Collection {
        return new Collection([]);
    }

    public function mapped() {
        return $this->related()->map(fn () => $this);
    }
}
PHP)
        ->getExpressionType('(new Bar(42))->mapped()');

    expect($type->toString())->toBe('Illuminate\Support\Collection<int|string, Bar<int(42)>>');
});
