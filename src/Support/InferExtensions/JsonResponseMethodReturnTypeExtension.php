<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\MethodCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\MethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Symfony\Component\HttpFoundation\JsonResponse;

class JsonResponseMethodReturnTypeExtension implements MethodReturnTypeExtension
{
    public function shouldHandle(ObjectType $type): bool
    {
        return $type->isInstanceOf(JsonResponse::class);
    }

    public function getMethodReturnType(MethodCallEvent $event): ?Type
    {
        return match ($event->name) {
            'setData' => tap($event->getInstance(), function (Generic $instance) use ($event) {
                $instance->templateTypes[0] = $event->getArg('data', 0);
            }),
            default => null,
        };
    }
}
