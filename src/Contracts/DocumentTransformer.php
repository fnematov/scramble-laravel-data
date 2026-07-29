<?php

namespace Fnematov\ScrambleLaravelData\Contracts;

use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;

interface DocumentTransformer
{
    public function handle(OpenApi $document, OpenApiContext $context);
}
