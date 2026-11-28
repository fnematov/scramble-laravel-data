<?php

namespace Fnematov\ScrambleLaravelData\Support\Type;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\ReferenceResolutionEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\ResolvingType;
use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\PropertyFetchReferenceType;

class PropertyFetch implements ResolvingType
{
    public function resolve(ReferenceResolutionEvent $event): ?Type
    {
        $type = $event->type;

        if (! $type instanceof Generic || $type->name !== self::class) {
            return null;
        }

        if (count($type->templateTypes) !== 2) {
            return null;
        }

        [$objectType, $propertyNameType] = $type->templateTypes;

        if (! $objectType instanceof ObjectType || ! $propertyNameType instanceof LiteralStringType) {
            return null;
        }

        return ReferenceTypeResolver::getInstance()->resolve(
            new GlobalScope,
            new PropertyFetchReferenceType($objectType, $propertyNameType->value),
        );
    }
}
