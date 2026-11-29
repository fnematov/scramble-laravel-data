<?php

namespace Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders;

use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassPropertyDefinition;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\NeverType;
use Fnematov\ScrambleLaravelData\Support\Type\TypeHelper;
use Fnematov\ScrambleLaravelData\Support\Type\Union;
use ReflectionClass;
use ReflectionEnum;
use ReflectionEnumBackedCase;

trait BuildsEnumDefinition
{
    /**
     * @param  ReflectionClass<object>  $reflection
     */
    private function buildEnumDefinition(ReflectionClass $reflection, ClassDefinition $definition): void
    {
        if (! enum_exists($name = $reflection->getName())) {
            return;
        }

        $enum = new ReflectionEnum($name);
        $names = [];
        $values = [];

        foreach ($enum->getCases() as $case) {
            $names[] = new LiteralStringType($case->getName());
            $value = $case instanceof ReflectionEnumBackedCase
                ? TypeHelper::createTypeFromValue($case->getBackingValue())
                : null;
            $definition->enumCases[$case->getName()] = $value;

            if ($value) {
                $values[] = $value;
            }
        }

        $definition->properties['name'] = new ClassPropertyDefinition(
            type: count($names) ? Union::wrap($names) : new NeverType,
        );

        if ($enum->isBacked()) {
            $definition->properties['value'] = new ClassPropertyDefinition(
                type: count($values) ? Union::wrap($values) : new NeverType,
            );
        }
    }
}
