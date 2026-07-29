<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\PropertyFetchEvent;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

interface PropertyTypeExtension extends InferExtension
{
    public function shouldHandle(ObjectType $type): bool;

    public function getPropertyType(PropertyFetchEvent $event): ?Type;
}
