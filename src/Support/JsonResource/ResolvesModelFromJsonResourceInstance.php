<?php

namespace Fnematov\ScrambleLaravelData\Support\JsonResource;

use Fnematov\ScrambleLaravelData\Infer\Contracts\Index;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Support\Helpers\JsonResourceHelper;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\TypeWalker;
use Illuminate\Database\Eloquent\Model;

trait ResolvesModelFromJsonResourceInstance
{
    private function resolveModelFromJsonResourceInstance(ObjectType $resourceType, Index $index): ?ObjectType
    {
        $modelType = (new TypeWalker)->first(
            $resourceType,
            fn (Type $type) => $type->isInstanceOf(Model::class),
        );

        if ($modelType instanceof TemplateType) {
            $modelType = $modelType->is;
        }

        if ($modelType instanceof ObjectType) {
            return $modelType;
        }

        $classDefinition = $index->getClass($resourceType->name);

        if (! $classDefinition instanceof ClassDefinition) {
            return null;
        }

        $modelType = JsonResourceHelper::modelType($classDefinition);

        return $modelType instanceof ObjectType ? $modelType : null;
    }
}
