<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\FunctionCallEvent;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

interface FunctionReturnTypeExtension extends InferExtension
{
    public function shouldHandle(string $name): bool;

    public function getFunctionReturnType(FunctionCallEvent $event): ?Type;
}
