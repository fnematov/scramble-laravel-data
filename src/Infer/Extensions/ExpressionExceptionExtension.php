<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions;

use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use PhpParser\Node\Expr;

/**
 * I know, this name cannot be pronounced from the first try.
 */
interface ExpressionExceptionExtension extends InferExtension
{
    /**
     * @return array<ObjectType|Generic> Possible extensions returned from an expression.
     */
    public function getException(Expr $node, Scope $scope): array;
}
