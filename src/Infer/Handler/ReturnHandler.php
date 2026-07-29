<?php

namespace Fnematov\ScrambleLaravelData\Infer\Handler;

use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Support\Type\TypeHelper;
use Fnematov\ScrambleLaravelData\Support\Type\VoidType;
use PhpParser\Node;

class ReturnHandler
{
    public function shouldHandle($node)
    {
        return $node instanceof Node\Stmt\Return_;
    }

    public function leave(Node\Stmt\Return_ $node, Scope $scope)
    {
        if (! $scope->isInFunction()) {
            return;
        }

        $fnDefinition = $scope->functionDefinition();

        $fnDefinition->type->setReturnType(
            TypeHelper::mergeTypes(
                $node->expr ? $scope->getType($node->expr) : new VoidType,
                $fnDefinition->type->getReturnType(),
            )
        );
    }
}
