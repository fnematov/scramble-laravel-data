<?php

namespace Fnematov\ScrambleLaravelData\Infer\Analyzer;

use Fnematov\ScrambleLaravelData\Infer\Context;
use Fnematov\ScrambleLaravelData\Infer\Definition\AttributeDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassPropertyDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\PendingDocComment;
use Fnematov\ScrambleLaravelData\Infer\Definition\PropertyVisibility;
use Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders\BuildsEnumDefinition;
use Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders\BuildsPropertyType;
use Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders\ReflectionPropertyPhpDocTypeExtractor;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\ClassDefinitionCreatedEvent;
use Fnematov\ScrambleLaravelData\Infer\Scope\Index;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Fnematov\ScrambleLaravelData\Support\Type\TypeHelper;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;
use Illuminate\Support\Str;
use ReflectionClass;

class ClassAnalyzer
{
    use BuildsEnumDefinition;
    use BuildsPropertyType;

    public function __construct(private Index $index) {}

    /**
     * @throws \ReflectionException
     */
    public function analyze(string $name): ClassDefinition
    {
        $classReflection = new ReflectionClass($name); // @phpstan-ignore argument.type

        $propertyPhpDocTypeExtractor = new ReflectionPropertyPhpDocTypeExtractor($classReflection);

        $parentName = ($classReflection->getParentClass() ?: null)?->name;

        $parentDefinition = $parentName ? $this->index->getClass($parentName) : null;

        $classDefinition = new ClassDefinition(
            name: $name,
            templateTypes: $parentDefinition?->templateTypes ?: [],
            properties: array_map(fn ($pd) => clone $pd, $parentDefinition?->properties ?: []),
            methods: array_map(fn ($md) => $md->copyFromParent(), $parentDefinition?->methods ?: []),
            parentFqn: $parentName,
        );

        /*
         * Traits get analyzed by embracing default behavior of PHP reflection: reflection properties and
         * reflection methods get copied into the class that uses the trait.
         */

        $this->buildEnumDefinition($classReflection, $classDefinition);

        foreach ($classReflection->isEnum() ? [] : $classReflection->getProperties() as $reflectionProperty) {
            if ($reflectionProperty->class !== $name) {
                continue;
            }

            if (array_key_exists($reflectionProperty->name, $classDefinition->properties)) {
                $classDefinition->properties[$reflectionProperty->name]->defaultType = $reflectionProperty->hasDefaultValue()
                    ? PropertyAnalyzer::from($reflectionProperty)->getDefaultType()
                    : null;

                continue;
            }

            if ($reflectionProperty->isStatic()) {
                $phpDocType = $propertyPhpDocTypeExtractor->getType($reflectionProperty->name);

                $declarationType = ($reflectionPropertyType = $reflectionProperty->getType())
                    ? TypeHelper::createTypeFromReflectionType($reflectionPropertyType)
                    : new UnknownType;

                $classDefinition->properties[$reflectionProperty->name] = new ClassPropertyDefinition(
                    type: $reflectionProperty->hasDefaultValue()
                        ? (TypeHelper::createTypeFromValue($reflectionProperty->getDefaultValue()) ?: $this->buildPropertyType($declarationType, $phpDocType))
                        : $this->buildPropertyType($declarationType, $phpDocType),
                    isStatic: $reflectionProperty->isStatic(),
                    visibility: PropertyVisibility::fromReflectionProperty($reflectionProperty),
                    attributes: AttributeDefinition::fromReflectionAttributesArray($reflectionProperty->getAttributes()),
                    pendingDocComment: ($docComment = $reflectionProperty->getDocComment() ?: null)
                        ? new PendingDocComment($docComment, declaringClass: $name)
                        : null,
                );
            } else {
                $phpDocType = $propertyPhpDocTypeExtractor->getType($reflectionProperty->name);

                $declarationType = ($reflectionPropertyType = $reflectionProperty->getType())
                    ? TypeHelper::createTypeFromReflectionType($reflectionPropertyType)
                    : new UnknownType;

                $expectedTemplateTypeName = 'T'.Str::studly($reflectionProperty->name);

                $existingPropertyTemplateType = collect($classDefinition->templateTypes)
                    ->first(fn (TemplateType $t) => $t->name === $expectedTemplateTypeName);

                $propertyTemplateType = $existingPropertyTemplateType ?: new TemplateType(
                    $expectedTemplateTypeName,
                    is: $this->buildPropertyType($declarationType, $phpDocType),
                );

                $classDefinition->properties[$reflectionProperty->name] = new ClassPropertyDefinition(
                    type: $propertyTemplateType,
                    defaultType: $reflectionProperty->hasDefaultValue()
                        ? PropertyAnalyzer::from($reflectionProperty)->getDefaultType()
                        : null,
                    visibility: PropertyVisibility::fromReflectionProperty($reflectionProperty),
                    attributes: AttributeDefinition::fromReflectionAttributesArray($reflectionProperty->getAttributes()),
                    pendingDocComment: ($docComment = $reflectionProperty->getDocComment() ?: null)
                        ? new PendingDocComment($docComment, declaringClass: $name)
                        : null,
                );

                if (! $existingPropertyTemplateType) {
                    $classDefinition->templateTypes[] = $propertyTemplateType;
                }
            }
        }

        foreach ($propertyPhpDocTypeExtractor->getClassDefinedPropertyTypes() as $name => $type) {
            if ($classReflection->hasProperty($name)) {
                continue;
            }

            $classDefinition->properties[$name] = new ClassPropertyDefinition(
                type: $type,
                visibility: PropertyVisibility::Public,
            );
        }

        $classDefinition->setIndex($this->index);

        $this->index->registerClassDefinition($classDefinition);

        Context::getInstance()->extensionsBroker->afterClassDefinitionCreated(new ClassDefinitionCreatedEvent($classDefinition->name, $classDefinition));

        return $classDefinition;
    }
}
