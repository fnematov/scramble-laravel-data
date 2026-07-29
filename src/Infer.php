<?php

namespace Fnematov\ScrambleLaravelData;

use Fnematov\ScrambleLaravelData\Configuration\InferConfig;
use Fnematov\ScrambleLaravelData\Infer\Analyzer\ClassAnalyzer;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Scope\Index;

class Infer
{
    public function __construct(
        public Index $index,
        public InferConfig $config,
    ) {}

    public function analyzeClass(string $class): ClassDefinition
    {
        if (! $this->index->getClassDefinition($class)) {
            $this->index->registerClassDefinition(
                (new ClassAnalyzer($this->index))->analyze($class)
            );
        }

        return $this->index->getClassDefinition($class);
    }

    public function configure(): InferConfig
    {
        return $this->config;
    }
}
