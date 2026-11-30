<?php

namespace Fnematov\ScrambleLaravelData\Infer\Services;

use Fnematov\ScrambleLaravelData\Support\Type\AbstractTypeVisitor;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayItemType_;
use Fnematov\ScrambleLaravelData\Support\Type\ConcatenatedStringType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralIntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

class ArrayKeysInliningTypeVisitor extends AbstractTypeVisitor
{
    public function leave(Type $type): ?Type
    {
        if (! $type instanceof ArrayItemType_) {
            return null;
        }

        if (! $keyType = $type->keyType) {
            return null;
        }

        $keyType = $keyType instanceof ConcatenatedStringType
            ? ConcatenatedStringType::fromParts($keyType->parts)
            : $keyType;

        if (
            ! $keyType instanceof LiteralIntegerType
            && ! $keyType instanceof LiteralStringType
        ) {
            return null;
        }

        $type->key = $keyType->getValue();

        return $type;
    }
}
