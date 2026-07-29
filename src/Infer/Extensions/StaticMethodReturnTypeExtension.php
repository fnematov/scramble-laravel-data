<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\StaticMethodCallEvent;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

interface StaticMethodReturnTypeExtension extends InferExtension
{
    public function shouldHandle(string $name): bool;

    public function getStaticMethodReturnType(StaticMethodCallEvent $event): ?Type;
}
