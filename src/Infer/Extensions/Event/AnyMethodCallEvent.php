<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions\Event;

use Fnematov\ScrambleLaravelData\Infer\Contracts\ArgumentTypeBag;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\Concerns\ArgumentTypesAware;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

class AnyMethodCallEvent
{
    use ArgumentTypesAware;

    public function __construct(
        public readonly Type $instance,
        public readonly string $name,
        public readonly Scope $scope,
        public readonly ArgumentTypeBag $arguments,
        public readonly ?string $methodDefiningClassName,
    ) {}

    public function getDefinition(): ?ClassDefinition
    {
        return $this->instance instanceof ObjectType
            ? $this->scope->index->getClass($this->instance->name)
            : null;
    }

    public function getInstance(): Type
    {
        return $this->instance;
    }

    public function getName(): string
    {
        return $this->name;
    }
}
