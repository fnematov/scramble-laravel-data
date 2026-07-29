<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions\Event;

use Fnematov\ScrambleLaravelData\Support\Type\Type;

class ReferenceResolutionEvent
{
    public function __construct(
        public Type $type,
    ) {}
}
