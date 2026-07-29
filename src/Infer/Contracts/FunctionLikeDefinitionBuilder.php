<?php

namespace Fnematov\ScrambleLaravelData\Infer\Contracts;

use Fnematov\ScrambleLaravelData\Infer\Definition\FunctionLikeDefinition;

interface FunctionLikeDefinitionBuilder
{
    public function build(): FunctionLikeDefinition;
}
