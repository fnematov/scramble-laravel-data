<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions\Event;

use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;

class ClassDefinitionCreatedEvent
{
    public function __construct(
        public readonly string $name,
        public readonly ClassDefinition $classDefinition,
    ) {}
}
