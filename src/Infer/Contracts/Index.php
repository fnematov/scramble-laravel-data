<?php

namespace Fnematov\ScrambleLaravelData\Infer\Contracts;

use Fnematov\ScrambleLaravelData\Infer\Contracts\ClassDefinition as ClassDefinitionContract;
use Fnematov\ScrambleLaravelData\Infer\Definition\FunctionLikeDefinition;

interface Index
{
    public function getFunction(string $name): ?FunctionLikeDefinition;

    public function getClass(string $name): ?ClassDefinitionContract;
}
