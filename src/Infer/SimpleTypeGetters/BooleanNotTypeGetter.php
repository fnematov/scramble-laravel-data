<?php

namespace Fnematov\ScrambleLaravelData\Infer\SimpleTypeGetters;

use Fnematov\ScrambleLaravelData\Support\Type\BooleanType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use PhpParser\Node;

class BooleanNotTypeGetter
{
    public function __invoke(Node\Expr\BooleanNot $node): Type
    {
        return new BooleanType;
    }
}
