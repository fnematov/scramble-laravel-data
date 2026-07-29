<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\ReferenceResolutionEvent;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

/** @internal */
interface TypeResolverExtension extends InferExtension
{
    public function resolve(ReferenceResolutionEvent $event): ?Type;
}
