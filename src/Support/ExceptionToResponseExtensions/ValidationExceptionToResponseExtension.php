<?php

namespace Fnematov\ScrambleLaravelData\Support\ExceptionToResponseExtensions;

use Fnematov\ScrambleLaravelData\Extensions\ExceptionToResponseExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types as OpenApiTypes;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ValidationExceptionToResponseExtension extends ExceptionToResponseExtension
{
    public function shouldHandle(Type $type)
    {
        return $type instanceof ObjectType
            && $type->isInstanceOf(ValidationException::class);
    }

    public function toResponse(Type $type)
    {
        $validationResponseBodyType = (new OpenApiTypes\ObjectType)
            ->addProperty(
                'message',
                (new OpenApiTypes\StringType)
                    ->setDescription('Errors overview.')
            )
            ->addProperty(
                'errors',
                (new OpenApiTypes\ObjectType)
                    ->setDescription('A detailed description of each field that failed validation.')
                    ->additionalProperties((new OpenApiTypes\ArrayType)->setItems(new OpenApiTypes\StringType))
            )
            ->setRequired(['message', 'errors']);

        return Response::make(422)
            ->setDescription('Validation error')
            ->setContent(
                'application/json',
                Schema::fromType($validationResponseBodyType),
            );
    }

    public function reference(ObjectType $type)
    {
        return new Reference('responses', Str::start($type->name, '\\'), $this->components);
    }
}
