<?php

namespace Fnematov\ScrambleLaravelData\Infer\Handler;

use Fnematov\ScrambleLaravelData\Infer\Definition\AttributeDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassPropertyDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\PendingDocComment;
use Fnematov\ScrambleLaravelData\Infer\Definition\PropertyVisibility;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Fnematov\ScrambleLaravelData\Support\Type\TypeHelper;
use Illuminate\Support\Str;
use PhpParser\Node;
use ReflectionProperty;

class PropertyHandler
{
    public function shouldHandle($node)
    {
        return $node instanceof Node\Stmt\Property;
    }

    public function leave(Node\Stmt\Property $node, Scope $scope)
    {
        if (! $classDefinition = $scope->classDefinition()) {
            // Anonymous class - not implemented yet.
            return;
        }

        $ownProperties = [];
        foreach ($node->props as $prop) {
            $annotatedType = isset($node->type)
                ? TypeHelper::createTypeFromTypeNode($node->type)
                : null;

            $attributes = [];
            $docComment = $node->getDocComment()?->getText();

            try {
                if (! class_exists($classDefinition->name)) {
                    throw new \ReflectionException;
                }

                $reflectionProperty = new ReflectionProperty($classDefinition->name, $prop->name->name);
                $attributes = AttributeDefinition::fromReflectionAttributesArray($reflectionProperty->getAttributes());

                if (! $docComment) {
                    $docComment = $reflectionProperty->getDocComment() ?: null;
                }
            } catch (\ReflectionException) {
            }

            $propertyDefinition = new ClassPropertyDefinition(
                type: new TemplateType($scope->makeConflictFreeTemplateName('T'.Str::studly($prop->name->name)), $annotatedType),
                defaultType: $prop->default ? $scope->getType($prop->default) : null,
                isStatic: $node->isStatic(),
                visibility: match (true) {
                    $node->isPrivate() => PropertyVisibility::Private,
                    $node->isProtected() => PropertyVisibility::Protected,
                    default => PropertyVisibility::Public,
                },
                attributes: $attributes,
                pendingDocComment: $docComment
                    ? new PendingDocComment($docComment, declaringClass: $classDefinition->name)
                    : null,
            );
            $ownProperties[$prop->name->name] = $propertyDefinition;
        }

        $classDefinition->properties = array_merge($classDefinition->properties, $ownProperties);

        $classDefinition->templateTypes = array_merge(
            $classDefinition->templateTypes,
            array_values(array_filter(array_map(
                fn (ClassPropertyDefinition $p) => $p->type instanceof TemplateType ? $p->type : null,
                $ownProperties,
            ))),
        );
    }
}
