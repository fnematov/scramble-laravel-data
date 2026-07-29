<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\MethodCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\StaticMethodCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\MethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Infer\Extensions\StaticMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\LaravelData\DataListResponse;
use Fnematov\ScrambleLaravelData\Support\LaravelData\DataPaginatedResponse;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\GenericClassStringType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Spatie\LaravelData\Data;

/**
 * Intercepts Data::paginated(), Data::list(), DataPaginatedResponse::from(),
 * and DataListResponse::from() calls to infer which Data class is used.
 */
class LaravelDataPaginatedInferExtension implements MethodReturnTypeExtension, StaticMethodReturnTypeExtension
{
    public function shouldHandle(ObjectType|string $type): bool
    {
        if (! class_exists(Data::class)) {
            return false;
        }

        if (is_string($type)) {
            return is_a($type, Data::class, true)
                || is_a($type, DataPaginatedResponse::class, true)
                || is_a($type, DataListResponse::class, true);
        }

        return $type->isInstanceOf(Data::class)
            || $type->isInstanceOf(DataPaginatedResponse::class)
            || $type->isInstanceOf(DataListResponse::class);
    }

    public function getMethodReturnType(MethodCallEvent $event): ?Type
    {
        if ($event->name === 'from' && $event->getInstance()->isInstanceOf(DataPaginatedResponse::class)) {
            return new Generic(DataPaginatedResponse::class, [$event->getArg('dataClass', 0)]);
        }

        if ($event->name === 'from' && $event->getInstance()->isInstanceOf(DataListResponse::class)) {
            return new Generic(DataListResponse::class, [$event->getArg('dataClass', 0)]);
        }

        return null;
    }

    public function getStaticMethodReturnType(StaticMethodCallEvent $event): ?Type
    {
        $callee = $event->getCallee();

        // Handle UserData::paginated($paginator)
        if ($event->name === 'paginated' && is_a($callee, Data::class, true)) {
            $dataClassType = new GenericClassStringType(new ObjectType($callee));

            return new Generic(DataPaginatedResponse::class, [$dataClassType]);
        }

        // Handle UserData::list($items)
        if ($event->name === 'list' && is_a($callee, Data::class, true)) {
            $dataClassType = new GenericClassStringType(new ObjectType($callee));

            return new Generic(DataListResponse::class, [$dataClassType]);
        }

        // Handle DataPaginatedResponse::from(UserData::class, $paginator)
        if ($event->name === 'from' && is_a($callee, DataPaginatedResponse::class, true)) {
            return new Generic(DataPaginatedResponse::class, [$event->getArg('dataClass', 0)]);
        }

        // Handle DataListResponse::from(UserData::class, $items)
        if ($event->name === 'from' && is_a($callee, DataListResponse::class, true)) {
            return new Generic(DataListResponse::class, [$event->getArg('dataClass', 0)]);
        }

        return null;
    }
}