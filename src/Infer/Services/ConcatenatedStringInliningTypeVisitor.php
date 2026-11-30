<?php

namespace Fnematov\ScrambleLaravelData\Infer\Services;

use Fnematov\ScrambleLaravelData\Support\Type\AbstractTypeVisitor;
use Fnematov\ScrambleLaravelData\Support\Type\ConcatenatedStringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

class ConcatenatedStringInliningTypeVisitor extends AbstractTypeVisitor
{
    public function leave(Type $type): ?Type
    {
        if (! $type instanceof ConcatenatedStringType) {
            return null;
        }

        return ConcatenatedStringType::fromParts($type->parts);
    }
}
