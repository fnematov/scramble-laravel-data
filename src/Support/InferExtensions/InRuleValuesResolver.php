<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\ReferenceResolutionEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\ResolvingType;
use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayItemType_;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Contracts\Support\Arrayable;

class InRuleValuesResolver implements ResolvingType
{
    public function resolve(ReferenceResolutionEvent $event): ?Type
    {
        $type = $event->type;
        if (! $type instanceof Generic || $type->name !== self::class || count($type->templateTypes) !== 2) {
            return null;
        }

        [$values, $arguments] = $type->templateTypes;

        if ($values instanceof ObjectType && $values->isInstanceOf(Arrayable::class)) {
            return ReferenceTypeResolver::getInstance()->resolve(
                new GlobalScope,
                new MethodCallReferenceType($values, 'toArray', []),
            );
        }

        if ($values instanceof KeyedArrayType || $values instanceof ArrayType) {
            return $values;
        }

        if (! $arguments instanceof KeyedArrayType) {
            return null;
        }

        return new KeyedArrayType(array_map(
            fn (ArrayItemType_ $item) => new ArrayItemType_(null, $item->value),
            $arguments->items,
        ));
    }
}
