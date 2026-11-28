<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Definition\ClassPropertyDefinition;
use Fnematov\ScrambleLaravelData\Infer\Extensions\AfterClassDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\ClassDefinitionCreatedEvent;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\TemplatePlaceholderType;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Fnematov\ScrambleLaravelData\Support\Type\VoidType;
use Illuminate\Validation\Rules\In;

class AfterInRuleDefinitionCreatedExtension implements AfterClassDefinitionCreatedExtension
{
    public function shouldHandle(string $name): bool
    {
        return $name === In::class;
    }

    public function afterClassDefinitionCreated(ClassDefinitionCreatedEvent $event): void
    {
        $definition = $event->classDefinition;

        $definition->templateTypes = [
            $tRule = new TemplateType('TRule', default: new LiteralStringType('in')),
            $tValues = new TemplateType('TValues'),
        ];

        $definition->properties['rule'] = new ClassPropertyDefinition(type: $tRule, defaultType: $tRule->default);
        $definition->properties['values'] = new ClassPropertyDefinition(type: $tValues);

        $definition->methods['__construct'] = new ShallowFunctionDefinition(
            type: new FunctionType(
                name: '__construct',
                arguments: ['values' => $tValues],
                returnType: new VoidType,
            ),
            definingClassName: In::class,
            selfOutType: new Generic('self', [
                new TemplatePlaceholderType,
                new Generic(InRuleValuesResolver::class, [$tValues, new TemplateType('Arguments')]),
            ]),
        );
    }
}
