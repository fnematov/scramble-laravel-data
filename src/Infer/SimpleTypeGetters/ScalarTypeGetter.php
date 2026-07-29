<?php

namespace Fnematov\ScrambleLaravelData\Infer\SimpleTypeGetters;

use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralFloatType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralIntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;
use PhpParser\Node;

class ScalarTypeGetter
{
    public function __invoke(Node\Scalar $node): Type
    {
        if ($node instanceof Node\Scalar\String_) {
            return new LiteralStringType($node->value);
        }

        if ($node instanceof Node\Scalar\LNumber) {
            return new LiteralIntegerType($node->value);
        }

        if ($node instanceof Node\Scalar\DNumber) {
            return new LiteralFloatType($node->value);
        }

        return new UnknownType('Cannot get type from scalar');
    }
}
