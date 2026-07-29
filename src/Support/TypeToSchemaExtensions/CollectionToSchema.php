<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Support\Collection;

class CollectionToSchema extends TypeToSchemaExtension
{
    public function shouldHandle(Type $type)
    {
        return $type instanceof Generic
            && count($type->templateTypes) === 2
            && $type->isInstanceOf(Collection::class);
    }

    /**
     * @param  Generic  $type
     */
    public function toSchema(Type $type)
    {
        $type = new ArrayType(value: $type->templateTypes[1]/* TValue */);

        return $this->openApiTransformer->transform($type);
    }
}
