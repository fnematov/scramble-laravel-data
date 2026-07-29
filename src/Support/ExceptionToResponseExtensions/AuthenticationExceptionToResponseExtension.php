<?php

namespace Fnematov\ScrambleLaravelData\Support\ExceptionToResponseExtensions;

use Fnematov\ScrambleLaravelData\Extensions\ExceptionToResponseExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types as OpenApiTypes;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Str;

class AuthenticationExceptionToResponseExtension extends ExceptionToResponseExtension
{
    public function shouldHandle(Type $type)
    {
        return $type instanceof ObjectType
            && $type->isInstanceOf(AuthenticationException::class);
    }

    public function toResponse(Type $type)
    {
        $responseBodyType = (new OpenApiTypes\ObjectType)
            ->addProperty(
                'message',
                (new OpenApiTypes\StringType)
                    ->setDescription('Error overview.')
            )
            ->setRequired(['message']);

        return Response::make(401)
            ->setDescription('Unauthenticated')
            ->setContent(
                'application/json',
                Schema::fromType($responseBodyType),
            );
    }

    public function reference(ObjectType $type)
    {
        return new Reference('responses', Str::start($type->name, '\\'), $this->components);
    }
}
