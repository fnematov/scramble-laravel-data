<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Definition\ClassPropertyDefinition;
use Fnematov\ScrambleLaravelData\Infer\Extensions\AfterClassDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\ClassDefinitionCreatedEvent;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayItemType_;
use Fnematov\ScrambleLaravelData\Support\Type\ConditionalType;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\NullType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\SelfType;
use Fnematov\ScrambleLaravelData\Support\Type\TemplatePlaceholderType;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Fnematov\ScrambleLaravelData\Support\Type\VoidType;
use Illuminate\Validation\Rules\Enum;
use UnitEnum;

class AfterEnumRuleDefinitionCreatedExtension implements AfterClassDefinitionCreatedExtension
{
    public function shouldHandle(string $name): bool
    {
        return $name === Enum::class;
    }

    public function afterClassDefinitionCreated(ClassDefinitionCreatedEvent $event): void
    {
        $definition = $event->classDefinition;

        $definition->templateTypes = [
            $tType = new TemplateType('TType'),
            new TemplateType('TValidator', default: new NullType),
            new TemplateType('TOnly', default: new KeyedArrayType),
            new TemplateType('TExcept', default: new KeyedArrayType),
        ];

        foreach (['type', 'validator', 'only', 'except'] as $index => $property) {
            $template = $definition->templateTypes[$index];
            $definition->properties[$property] = new ClassPropertyDefinition(
                type: $template,
                defaultType: $template->default,
            );
        }

        $definition->methods['__construct'] = new ShallowFunctionDefinition(
            type: new FunctionType(
                name: '__construct',
                arguments: ['type' => $tType],
                returnType: new VoidType,
            ),
            definingClassName: Enum::class,
            selfOutType: new Generic('self', [
                $tType,
                new TemplatePlaceholderType,
                new TemplatePlaceholderType,
                new TemplatePlaceholderType,
            ]),
        );

        $definition->methods['setValidator'] = $this->buildSetter('setValidator', 'validator', 1);
        $definition->methods['only'] = $this->buildSetter('only', 'values', 2);
        $definition->methods['except'] = $this->buildSetter('except', 'values', 3);
    }

    private function buildSetter(string $method, string $argument, int $templateIndex): ShallowFunctionDefinition
    {
        $value = new TemplateType('TValue');
        $assigned = $argument === 'values'
            ? new ConditionalType(
                $value,
                new ObjectType(UnitEnum::class),
                new KeyedArrayType([new ArrayItemType_(null, $value)]),
                $value,
            )
            : $value;

        $templates = [
            new TemplatePlaceholderType,
            new TemplatePlaceholderType,
            new TemplatePlaceholderType,
            new TemplatePlaceholderType,
        ];
        $templates[$templateIndex] = $assigned;

        return new ShallowFunctionDefinition(
            type: tap(new FunctionType(
                name: $method,
                arguments: [$argument => $value],
                returnType: new SelfType(Enum::class),
            ), function (FunctionType $type) use ($value) {
                $type->templates = [$value];
            }),
            definingClassName: Enum::class,
            selfOutType: new Generic('self', $templates),
        );
    }
}
