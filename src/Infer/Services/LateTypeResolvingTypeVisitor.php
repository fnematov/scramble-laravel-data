<?php

namespace Fnematov\ScrambleLaravelData\Infer\Services;

use Fnematov\ScrambleLaravelData\Infer\Context;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\ReferenceResolutionEvent;
use Fnematov\ScrambleLaravelData\Support\Type\AbstractTypeVisitor;
use Fnematov\ScrambleLaravelData\Support\Type\Contracts\LateResolvingType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

class LateTypeResolvingTypeVisitor extends AbstractTypeVisitor
{
    public function leave(Type $type): ?Type
    {
        if ($type instanceof LateResolvingType && $type->isResolvable()) {
            return $type->resolve();
        }

        if ($newType = Context::getInstance()->extensionsBroker->getResolvedType(new ReferenceResolutionEvent($type))) {
            return $newType;
        }

        return null;
    }
}
