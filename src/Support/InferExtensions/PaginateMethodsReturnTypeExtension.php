<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\AnyMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\AnyMethodCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\StaticMethodCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\StaticMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\MixedType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\TypeWalker;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;
use Illuminate\Contracts\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Contracts\Database\Query\Builder as BaseBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Laravel\Scout\Builder as ScoutBuilder;

class PaginateMethodsReturnTypeExtension implements AnyMethodReturnTypeExtension, StaticMethodReturnTypeExtension
{
    const PAGINATE_METHODS = [
        'paginate',
        'simplePaginate',
        'cursorPaginate',
        'fastPaginate',
        'simpleFastPaginate',
    ];

    public function shouldHandle(string $name): bool
    {
        return $this->isQueryLikeClass($name);
    }

    public function getStaticMethodReturnType(StaticMethodCallEvent $event): ?Type
    {
        if (! in_array($event->name, PaginateMethodsReturnTypeExtension::PAGINATE_METHODS)) {
            return null;
        }

        return $this->getPaginatorType(
            $this->normalizeCalleeQueryBuilder($event->callee),
            $event->name,
        );
    }

    private function normalizeCalleeQueryBuilder(string $model): Generic
    {
        return new Generic(\Illuminate\Database\Eloquent\Builder::class, [
            new ObjectType($model),
        ]);
    }

    public function getMethodReturnType(AnyMethodCallEvent $event): ?Type
    {
        if (! in_array($event->name, PaginateMethodsReturnTypeExtension::PAGINATE_METHODS)) {
            return null;
        }

        $shouldBeHandled = $event->getInstance() instanceof UnknownType
            || $event->getInstance() instanceof MixedType
            || $this->isQueryLike($event->getInstance())
            || $this->isQueryLikeClass($event->getDefinition()?->getMethodDefinition($event->name)->definingClassName ?? '');

        if (! $shouldBeHandled) {
            return null;
        }

        return $this->getPaginatorType($event->getInstance(), $event->name);
    }

    private function getPaginatorType(Type $callee, string $name): Generic
    {
        $valueType = (new TypeWalker)->first(
            $callee,
            fn (Type $type) => $type->isInstanceOf(Model::class),
        ) ?: new UnknownType;

        return match ($name) {
            'paginate', 'fastPaginate' => new Generic(LengthAwarePaginator::class, [new IntegerType, $valueType]),
            'cursorPaginate' => new Generic(CursorPaginator::class, [new IntegerType, $valueType]),
            'simplePaginate', 'simpleFastPaginate' => new Generic(Paginator::class, [new IntegerType, $valueType]),
            default => throw new \Exception('Pagination method '.$name.' is not handled'),
        };
    }

    private function isQueryLike(Type $instance): bool
    {
        if (! $instance instanceof ObjectType) {
            return false;
        }

        return $this->isQueryLikeClass($instance->name);
    }

    private function isQueryLikeClass(string $class): bool
    {
        return collect([
            EloquentBuilder::class,
            BaseBuilder::class,
            ScoutBuilder::class,
            BelongsToMany::class,
            HasManyThrough::class,
            Model::class,
        ])->some(fn (string $queryClass) => is_a($class, $queryClass, true));
    }
}
