<?php

namespace Fnematov\ScrambleLaravelData\Infer\SimpleTypeGetters;

use Fnematov\ScrambleLaravelData\Support\Type\BooleanType;
use Fnematov\ScrambleLaravelData\Support\Type\FloatType;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\StringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;
use PhpParser\Node;

class CastTypeGetter
{
    public function __invoke(Node\Expr\Cast $node): Type
    {
        if ($node instanceof Node\Expr\Cast\Int_) {
            return new IntegerType;
        }

        if ($node instanceof Node\Expr\Cast\String_) {
            return new StringType;
        }

        if ($node instanceof Node\Expr\Cast\Bool_) {
            return new BooleanType;
        }

        if ($node instanceof Node\Expr\Cast\Double) {
            return new FloatType; // @todo: not really, there are real, double, float
        }

        return new UnknownType('Cannot get type from cast');
    }
}
