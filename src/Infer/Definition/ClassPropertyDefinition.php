<?php

namespace Fnematov\ScrambleLaravelData\Infer\Definition;

use Fnematov\ScrambleLaravelData\Support\Type\Type;

class ClassPropertyDefinition
{
    public function __construct(
        public Type $type,
        public ?Type $defaultType = null,
    ) {}
}
