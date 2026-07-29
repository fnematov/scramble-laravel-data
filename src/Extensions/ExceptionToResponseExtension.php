<?php

namespace Fnematov\ScrambleLaravelData\Extensions;

use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

abstract class ExceptionToResponseExtension
{
    protected Infer $infer;

    protected TypeTransformer $openApiTransformer;

    protected Components $components;

    public function __construct(Infer $infer, TypeTransformer $openApiTransformer, Components $components)
    {
        $this->infer = $infer;
        $this->openApiTransformer = $openApiTransformer;
        $this->components = $components;
    }

    public function toResponse(Type $type)
    {
        return null;
    }
}
