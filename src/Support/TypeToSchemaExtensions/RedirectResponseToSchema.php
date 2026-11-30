<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Header;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralIntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Symfony\Component\HttpFoundation\RedirectResponse;

class RedirectResponseToSchema extends TypeToSchemaExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType
            && $type->isInstanceOf(RedirectResponse::class);
    }

    /**
     * @param  ObjectType  $type
     */
    public function toResponse(Type $type): Response
    {
        $statusType = $type instanceof Generic
            ? ($type->templateTypes[1 /* TStatus */] ?? null)
            : null;

        return Response::make($statusType instanceof LiteralIntegerType ? $statusType->value : 302)
            ->addHeader('Location', new Header(required: true, schema: Schema::fromType(new StringType)));
    }
}
