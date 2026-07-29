<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer;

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
