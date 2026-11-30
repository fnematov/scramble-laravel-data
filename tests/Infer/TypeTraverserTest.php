<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer;

use Fnematov\ScrambleLaravelData\Support\Type\AbstractTypeVisitor;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\TypeTraverser;

test('mutates type', function () {
    $traverser = new TypeTraverser([
        new class
        {
            public function enter(Type $type) {}

            public function leave(Type $type)
            {
                if ($type instanceof ObjectType && $type->name === 'replace_me') {
                    return new LiteralStringType('replaced');
                }

                return null;
            }
        },
    ]);

    $type = new Generic('self', [
        new ObjectType('replace_me'),
    ]);

    $traverser->traverse($type);
})->skip();

test('replaces each occurrence of a shared type', function () {
    $traverser = new TypeTraverser([
        new class extends AbstractTypeVisitor
        {
            public function leave(Type $type): ?Type
            {
                return $type instanceof ObjectType && $type->name === 'replace_me'
                    ? new LiteralStringType('replaced')
                    : null;
            }
        },
    ]);

    $shared = new ObjectType('replace_me');

    $type = $traverser->traverse(new Generic('self', [$shared, $shared]));

    expect($type->toString())->toBe('self<string(replaced), string(replaced)>');
});
