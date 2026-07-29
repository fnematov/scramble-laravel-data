<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\VoidType;

class VoidTypeToSchema extends TypeToSchemaExtension
{
    public function shouldHandle(Type $type)
    {
        return $type instanceof VoidType;
    }

    /**
     * @param  Generic  $type
     */
    public function toResponse(Type $type)
    {
        return Response::make(200);
    }
}
