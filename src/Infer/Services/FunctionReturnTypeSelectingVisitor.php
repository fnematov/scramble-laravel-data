<?php

namespace Fnematov\ScrambleLaravelData\Infer\Services;

use Fnematov\ScrambleLaravelData\Support\Type\AbstractTypeVisitor;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;

class FunctionReturnTypeSelectingVisitor extends AbstractTypeVisitor
{
    public function leave(Type $type): ?Type
    {
        if (! $type instanceof FunctionType) {
            return null;
        }

        $inferred = $type->getReturnType();
        $declared = $type->declaredReturnType;

        if (
            $inferred->getAttribute('fromScrambleReturn') === true
            || ! $declared
            || $declared instanceof UnknownType
            || $inferred instanceof TemplateType
            || $declared->accepts($inferred)
            || $inferred->acceptedBy($declared)
        ) {
            return null;
        }

        $type->setReturnType($declared);

        return null;
    }
}
