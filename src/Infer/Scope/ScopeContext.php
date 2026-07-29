<?php

namespace Fnematov\ScrambleLaravelData\Infer\Scope;

use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\FunctionLikeDefinition;

class ScopeContext
{
    public function __construct(
        public ?ClassDefinition $classDefinition = null,
        public ?FunctionLikeDefinition $functionDefinition = null,
    ) {}

    public function setClassDefinition(ClassDefinition $classDefinition): ScopeContext
    {
        $this->classDefinition = $classDefinition;

        return $this;
    }

    public function setFunctionDefinition(FunctionLikeDefinition $functionDefinition)
    {
        $this->functionDefinition = $functionDefinition;

        return $this;
    }
}
