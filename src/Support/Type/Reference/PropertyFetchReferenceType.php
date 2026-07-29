<?php

namespace Fnematov\ScrambleLaravelData\Support\Type\Reference;

use Fnematov\ScrambleLaravelData\Support\Type\Type;

class PropertyFetchReferenceType extends AbstractReferenceType
{
    public function __construct(
        public Type $object,
        public string $propertyName,
    ) {}

    public function nodes(): array
    {
        return ['object'];
    }

    public function toString(): string
    {
        return "(#{$this->object->toString()}).{$this->propertyName}";
    }
}
