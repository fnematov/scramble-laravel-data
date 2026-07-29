<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\MethodCallEvent;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;

interface MethodCallExceptionsExtension extends InferExtension
{
    public function shouldHandle(ObjectType $type): bool;

    /**
     * @return array<ObjectType>
     */
    public function getMethodCallExceptions(MethodCallEvent $event): array;
}
