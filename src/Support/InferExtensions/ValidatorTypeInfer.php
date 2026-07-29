<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\ExpressionTypeInferExtension;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\TypeHelper;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use PhpParser\Node;
use PhpParser\Node\Expr;

class ValidatorTypeInfer implements ExpressionTypeInferExtension
{
    public function getType(Expr $node, Scope $scope): ?Type
    {
        // Validator::make
        if (
            $node instanceof Node\Expr\StaticCall
            && ($node->class instanceof Node\Name && is_a($node->class->toString(), ValidatorFacade::class, true))
        ) {
            return new Generic(Validator::class, [
                TypeHelper::getArgType($scope, $node->args, ['rules', 1]),
            ]);
        }

        return null;
    }
}
