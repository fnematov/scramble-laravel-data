<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\MethodCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\StaticMethodCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\MethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Infer\Extensions\StaticMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\LaravelData\DataListResponse;
use Fnematov\ScrambleLaravelData\Support\LaravelData\DataPaginatedResponse;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\GenericClassStringType;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Contracts\Pagination\CursorPaginator as CursorPaginatorContract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Enumerable;
use Spatie\LaravelData\CursorPaginatedDataCollection;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\PaginatedDataCollection;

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
        if ($event->name === 'paginated' && is_string($callee) && is_a($callee, Data::class, true)) {
            $dataClassType = new GenericClassStringType(new ObjectType($callee));

            return new Generic(DataPaginatedResponse::class, [$dataClassType]);
        }

        // Handle UserData::list($items)
        if ($event->name === 'list' && is_string($callee) && is_a($callee, Data::class, true)) {
            $dataClassType = new GenericClassStringType(new ObjectType($callee));

            return new Generic(DataListResponse::class, [$dataClassType]);
        }

        // Handle UserData::collect($items, $into)
        if ($event->name === 'collect' && is_a($callee, Data::class, true)) {
            return $this->collectReturnType(is_string($callee) ? $callee : $callee::class, $event->getArg('items', 0), $event->getArg('into', 1));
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

    /**
     * collect() returns `$into` when given, otherwise the same kind of collection it was given, holding the Data class.
     */
    private function collectReturnType(string $dataClass, Type $items, Type $into): ?Type
    {
        $item = new ObjectType($dataClass);

        $intoClass = match (true) {
            $into instanceof GenericClassStringType && $into->type instanceof ObjectType => $into->type->name,
            $into instanceof LiteralStringType => $into->value,
            default => null,
        };

        if ($intoClass === 'array') {
            return new ArrayType($item);
        }

        if ($intoClass !== null) {
            return $this->isCollection($intoClass) ? new Generic($intoClass, [new IntegerType, $item]) : null;
        }

        if ($items instanceof ArrayType || $items instanceof KeyedArrayType) {
            return new ArrayType($item);
        }

        if (! $items instanceof ObjectType) {
            return null;
        }

        $paginatorClass = match (true) {
            $items->isInstanceOf(LengthAwarePaginatorContract::class) => LengthAwarePaginator::class,
            $items->isInstanceOf(CursorPaginatorContract::class) => CursorPaginator::class,
            $items->isInstanceOf(PaginatorContract::class) => Paginator::class,
            default => null,
        };

        if ($paginatorClass) {
            return new Generic($paginatorClass, [new IntegerType, $item]);
        }

        return $this->isCollection($items->name) ? new Generic($items->name, [new IntegerType, $item]) : null;
    }

    private function isCollection(string $className): bool
    {
        return is_a($className, Enumerable::class, true)
            || is_a($className, DataCollection::class, true)
            || is_a($className, PaginatedDataCollection::class, true)
            || is_a($className, CursorPaginatedDataCollection::class, true);
    }
}
