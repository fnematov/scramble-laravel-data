<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\ClassDefinitionCreatedEvent;

interface AfterClassDefinitionCreatedExtension extends InferExtension
{
    public function shouldHandle(string $name): bool;

    public function afterClassDefinitionCreated(ClassDefinitionCreatedEvent $event);
}
