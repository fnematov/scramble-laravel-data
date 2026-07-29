<?php

namespace Fnematov\ScrambleLaravelData\Infer\Definition;

use Fnematov\ScrambleLaravelData\Infer\Contracts\ClassDefinition as ClassDefinitionContract;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition as ClassDefinitionData;
use Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders\FunctionLikeReflectionDefinitionBuilder;
use ReflectionClass;
use ReflectionException;

class LazyShallowClassDefinition implements ClassDefinitionContract
{
    public function __construct(
        public ClassDefinitionContract $definition,
    ) {}

    public function getMethod(string $name): ?FunctionLikeDefinition
    {
        $data = $this->getData();

        if (isset($data->methods[$name])) {
            return $data->methods[$name];
        }

        try {
            $reflection = (new ReflectionClass($data->name))->getMethod($name);
        } catch (ReflectionException) {
            return null;
        }

        return $data->methods[$name] = (new FunctionLikeReflectionDefinitionBuilder($name, $reflection))->build();
    }

    public function getData(): ClassDefinitionData
    {
        return $this->definition->getData();
    }
}
