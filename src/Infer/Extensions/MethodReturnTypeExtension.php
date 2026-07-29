<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\MethodCallEvent;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

interface MethodReturnTypeExtension extends InferExtension
{
    public function shouldHandle(ObjectType $type): bool;

    public function getMethodReturnType(MethodCallEvent $event): ?Type;
}
