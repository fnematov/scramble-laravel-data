<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType as OpenApiObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Support\Collection;

class CollectionToSchema extends TypeToSchemaExtension
{
    public function shouldHandle(Type $type)
    {
        return $type instanceof ObjectType && $type->isInstanceOf(Collection::class);
    }

    /**
     * @param  ObjectType  $type
     */
    public function toSchema(Type $type)
    {
        if ($type instanceof Generic && array_key_exists(1, $type->templateTypes)) {
            return $this->openApiTransformer->transform(new ArrayType(value: $type->templateTypes[1]/* TValue */));
        }

        return new OpenApiObjectType;
    }
}
