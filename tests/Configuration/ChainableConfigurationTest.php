<?php

use Fnematov\ScrambleLaravelData\Configuration\DocumentTransformers;
use Fnematov\ScrambleLaravelData\Configuration\OperationTransformers;
use Fnematov\ScrambleLaravelData\Configuration\ServerVariables;

it('declares a static return type on every chainable configuration method, so a chained call stays typed', function (string $class, string $method) {
    expect((string) (new ReflectionMethod($class, $method))->getReturnType())->toBe('static');
})->with([
    [OperationTransformers::class, 'append'],
    [OperationTransformers::class, 'prepend'],
    [OperationTransformers::class, 'use'],
    [DocumentTransformers::class, 'append'],
    [DocumentTransformers::class, 'prepend'],
    [DocumentTransformers::class, 'use'],
    [ServerVariables::class, 'use'],
]);

it('chains operation transformer configuration', function () {
    $transformers = (new OperationTransformers)->use([fn () => null])->append(fn () => null)->prepend(fn () => null);

    expect($transformers)->toBeInstanceOf(OperationTransformers::class)
        ->and($transformers->all())->toHaveCount(3);
});
