<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions;

use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use PhpParser\Node\Expr;

interface ExpressionTypeInferExtension extends InferExtension
{
    public function getType(Expr $node, Scope $scope): ?Type;
}
