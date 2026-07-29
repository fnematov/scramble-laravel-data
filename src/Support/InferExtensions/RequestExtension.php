<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\MethodCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\MethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Http\Request;

class RequestExtension implements MethodReturnTypeExtension
{
    public function shouldHandle(ObjectType $type): bool
    {
        return $type->isInstanceOf(Request::class);
    }

    public function getMethodReturnType(MethodCallEvent $event): ?Type
    {
        return match ($event->getName()) {
            'user' => new ObjectType($this->getUserModelClass()),
            default => null,
        };
    }

    protected function getUserModelClass(): string
    {
        $model = config('auth.providers.users.model');

        if ($model && is_string($model) && class_exists($model)) {
            return $model;
        }

        if (class_exists($model = \App\Models\User::class)) {
            return $model;
        }

        if (class_exists($model = \App\User::class)) {
            return $model;
        }

        return \App\Models\User::class; // @phpstan-ignore class.notFound
    }
}
