<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions\Event;

use Fnematov\ScrambleLaravelData\Infer\Contracts\ArgumentTypeBag;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\Concerns\ArgumentTypesAware;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;

class StaticMethodCallEvent
{
    use ArgumentTypesAware;

    public function __construct(
        public readonly string $callee,
        public readonly string $name,
        public readonly Scope $scope,
        public readonly ArgumentTypeBag $arguments,
    ) {}

    public function getDefinition()
    {
        return $this->scope->index->getClass($this->getCallee());
    }

    public function getCallee()
    {
        return $this->callee;
    }

    public function getName()
    {
        return $this->name;
    }
}
