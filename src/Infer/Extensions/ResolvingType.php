<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\ReferenceResolutionEvent;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

/** @internal */
interface ResolvingType
{
    public function resolve(ReferenceResolutionEvent $event): ?Type;
}
