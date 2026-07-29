<?php

namespace Fnematov\ScrambleLaravelData\Infer\Services;

use Fnematov\ScrambleLaravelData\Support\Type\AbstractTypeVisitor;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\TypeHelper;

class KeyedArrayUnpackingTypeVisitor extends AbstractTypeVisitor
{
    public function leave(Type $type): ?Type
    {
        if (! $type instanceof KeyedArrayType) {
            return null;
        }

        return TypeHelper::unpackIfArray($type);
    }
}
