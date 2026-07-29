<?php

namespace Fnematov\ScrambleLaravelData\Infer\Definition;

use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;

class ShallowClassDefinition extends ClassDefinition
{
    protected function lazilyLoadMethodDefinition(string $name): ?FunctionLikeDefinition
    {
        return $this->methods[$name] ?? null;
    }

    public function getMethodDefinition(string $name, Scope $scope = new GlobalScope, array $indexBuilders = [], bool $withSideEffects = false): ?FunctionLikeDefinition
    {
        if ($this->isMethodDefinedInNonAstAnalyzableTrait($name)) {
            return $this->getFunctionLikeDefinitionBuiltFromReflection($name);
        }

        return $this->getMethodDefinitionWithoutAnalysis($name) ?: $this->getFunctionLikeDefinitionBuiltFromReflection($name);
    }
}
