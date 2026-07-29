<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions\Event;

use Fnematov\ScrambleLaravelData\Infer\Contracts\ArgumentTypeBag;
use Fnematov\ScrambleLaravelData\Infer\Definition\FunctionLikeDefinition;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\Concerns\ArgumentTypesAware;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use PhpParser\Node\Expr\CallLike;

class SideEffectCallEvent
{
    use ArgumentTypesAware;

    public function __construct(
        public readonly FunctionLikeDefinition $definition,
        public readonly FunctionLikeDefinition $calledDefinition,
        public readonly CallLike $node,
        public readonly Scope $scope,
        public readonly ArgumentTypeBag $arguments,
    ) {}
}
