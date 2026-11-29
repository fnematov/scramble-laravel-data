<?php

namespace Fnematov\ScrambleLaravelData\Infer\Services;

use Fnematov\ScrambleLaravelData\Support\Type\AbstractTypeVisitor;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\TypeHelper;
use Fnematov\ScrambleLaravelData\Support\Type\Union;

class UnionNormalizingTypeVisitor extends AbstractTypeVisitor
{
    public function leave(Type $type): ?Type
    {
        if (! $type instanceof Union) {
            return null;
        }

        return TypeHelper::mergeTypes(...$type->types)
            ->setOriginal($type->getOriginal()) // @phpstan-ignore method.deprecated, method.deprecated
            ->mergeAttributes($type->attributes())
            ->widen();
    }
}
