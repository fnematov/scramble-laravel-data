<?php

namespace Fnematov\ScrambleLaravelData\Infer\Contracts;

use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition as ClassDefinitionData;
use Fnematov\ScrambleLaravelData\Infer\Definition\FunctionLikeDefinition;

interface ClassDefinition
{
    public function getMethod(string $name): ?FunctionLikeDefinition;

    public function getData(): ClassDefinitionData;
}
