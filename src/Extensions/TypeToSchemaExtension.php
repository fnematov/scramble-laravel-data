<?php

namespace Fnematov\ScrambleLaravelData\Extensions;

use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type as OpenApiType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\UnknownType;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

abstract class TypeToSchemaExtension
{
    public function __construct(protected Infer $infer, protected TypeTransformer $openApiTransformer, protected Components $components) {}

    /**
     * @param  Type  $type  The type being transformed to schema.
     * @param  ?OpenApiType  $previousExtensionResult  The resulting schema from a previous extension.
     */
    public function toSchema(Type $type)
    {
        return new UnknownType;
    }

    /**
     * @param  Type  $type  The type being transformed to response.
     * @param  ?Response  $previousExtensionResult  The resulting response from a previous extension.
     */
    public function toResponse(Type $type)
    {
        return null;
    }
}
