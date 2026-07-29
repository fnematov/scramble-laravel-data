<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\AnyMethodCallEvent;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

interface AnyMethodReturnTypeExtension extends InferExtension
{
    public function getMethodReturnType(AnyMethodCallEvent $event): ?Type;
}
