<?php

namespace Fnematov\ScrambleLaravelData\Infer\Handler;

use Fnematov\ScrambleLaravelData\Infer\Extensions\ExpressionExceptionExtension;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use PhpParser\Node;

class ExceptionInferringExtensions
{
    /** @var ExpressionExceptionExtension[] */
    private array $extensions;

    public function __construct(array $extensions = [])
    {
        $this->extensions = $extensions;
    }

    public function shouldHandle($node)
    {
        return $node instanceof Node\Expr;
    }

    public function leave(Node\Expr $node, Scope $scope)
    {
        if (! $scope->isInFunction()) {
            return;
        }

        $fnDefinition = $scope->functionDefinition();

        foreach ($this->extensions as $extension) {
            if (! count($exceptions = $extension->getException($node, $scope))) {
                continue;
            }

            $fnDefinition->type->exceptions = array_merge($fnDefinition->type->exceptions, $exceptions);
        }
    }
}
