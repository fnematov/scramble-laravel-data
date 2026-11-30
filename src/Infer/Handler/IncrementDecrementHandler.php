<?php

namespace Fnematov\ScrambleLaravelData\Infer\Handler;

use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Support\Type\BinaryOpType;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerType;
use PhpParser\Node;
use PhpParser\Node\Expr;

class IncrementDecrementHandler
{
    public function shouldHandle(Node $node): bool
    {
        return $node instanceof Expr\PreInc
            || $node instanceof Expr\PostInc
            || $node instanceof Expr\PreDec
            || $node instanceof Expr\PostDec;
    }

    public function leave(Expr\PreInc|Expr\PostInc|Expr\PreDec|Expr\PostDec $node, Scope $scope): void
    {
        $previousType = $scope->getType($node->var);
        $type = new BinaryOpType(
            $previousType,
            new IntegerType, // Widen numeric literals while retaining arithmetic inference rules.
            $node instanceof Expr\PreInc || $node instanceof Expr\PostInc ? '+' : '-',
        );

        if ($node->var instanceof Expr\Variable && is_string($node->var->name)) {
            $scope->addVariableType($node->getStartLine(), $node->var->name, $type);
        }

        $scope->setType(
            $node,
            $node instanceof Expr\PostInc || $node instanceof Expr\PostDec ? $previousType : $type,
        );
    }
}
