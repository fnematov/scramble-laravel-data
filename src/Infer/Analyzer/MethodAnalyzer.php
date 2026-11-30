<?php

namespace Fnematov\ScrambleLaravelData\Infer\Analyzer;

use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\FunctionLikeDefinition;
use Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders\FunctionLikeAstDefinitionBuilder;
use Fnematov\ScrambleLaravelData\Infer\Reflector\ClassReflector;
use Fnematov\ScrambleLaravelData\Infer\Scope\Index;
use Fnematov\ScrambleLaravelData\Infer\Services\FileNameResolver;

class MethodAnalyzer
{
    public function __construct(
        private Index $index,
        private ClassDefinition $classDefinition,
    ) {}

    public function analyze(FunctionLikeDefinition $methodDefinition, array $indexBuilders = [], bool $withSideEffects = false)
    {
        try {
            $node = $this->getClassReflector()->getMethod($methodDefinition->type->name)->getAstNode();
        } catch (\ReflectionException) {
            return null;
        }

        if (! $node) {
            return $methodDefinition;
        }

        return $this->classDefinition->methods[$methodDefinition->type->name] = (new FunctionLikeAstDefinitionBuilder(
            $methodDefinition->type->name,
            $node,
            $this->index,
            new FileNameResolver($this->getClassReflector()->getNameContext()),
            $this->classDefinition,
            $indexBuilders,
            $withSideEffects,
            declaringClassDefinition: $methodDefinition->definingClassName
                ? $this->index->getClassDefinition($methodDefinition->definingClassName)
                : null,
        ))->build();
    }

    private function getClassReflector(): ClassReflector
    {
        return ClassReflector::make($this->classDefinition->name);
    }
}
