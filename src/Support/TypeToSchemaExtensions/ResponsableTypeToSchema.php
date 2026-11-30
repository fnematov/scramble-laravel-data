<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Contracts\Support\Responsable;

class ResponsableTypeToSchema extends TypeToSchemaExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType
            && $type->isInstanceOf(Responsable::class);
    }

    /**
     * @param  ObjectType  $type
     */
    public function toResponse(Type $type): Response|Reference|null
    {
        $responseType = ReferenceTypeResolver::getInstance()
            ->resolve(
                new GlobalScope,
                new MethodCallReferenceType($type, 'toResponse', []),
            );

        // A responsable returning itself (like `RedirectResponse` since Laravel 13.37) would be handed back here forever.
        if ($responseType instanceof ObjectType && $responseType->name === $type->name) {
            return null;
        }

        return $this->openApiTransformer->toResponse($responseType);
    }
}
