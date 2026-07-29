<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions\Event;

use Fnematov\ScrambleLaravelData\Infer\Contracts\ArgumentTypeBag;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\Concerns\ArgumentTypesAware;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;

class MethodCallEvent
{
    use ArgumentTypesAware;

    public function __construct(
        public readonly ObjectType $instance,
        public readonly string $name,
        public readonly Scope $scope,
        public readonly ArgumentTypeBag $arguments,
        public readonly ?string $methodDefiningClassName,
    ) {}

    public function getDefinition()
    {
        return $this->scope->index->getClass($this->getInstance()->name);
    }

    public function getInstance()
    {
        return $this->instance;
    }

    public function getName()
    {
        return $this->name;
    }
}
