<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Definition\ClassPropertyDefinition;
use Fnematov\ScrambleLaravelData\Infer\Extensions\AfterClassDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\ClassDefinitionCreatedEvent;
use Fnematov\ScrambleLaravelData\Infer\Scope\Index;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\GenericClassStringType;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\MixedType;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;

class AfterResourceCollectionDefinitionCreatedExtension implements AfterClassDefinitionCreatedExtension
{
    public function __construct(private Index $index) {}

    public function shouldHandle(string $name): bool
    {
        return $name === ResourceCollection::class;
    }

    public function afterClassDefinitionCreated(ClassDefinitionCreatedEvent $event): void
    {
        $definition = $event->classDefinition;

        if ($definition->parentFqn) {
            $definition->templateTypes = $this->index->getClass($definition->parentFqn)->templateTypes ?? [];
        }

        $definition->templateTypes[] = $tCollects = new TemplateType(
            'TCollects', // @todo rename to TCollectedResource
            default: new UnknownType,
        );

        $definition->properties['collects'] = new ClassPropertyDefinition(
            type: new GenericClassStringType($tCollects),
            attributes: [],
        );

        $definition->properties['collection'] = new ClassPropertyDefinition(
            type: new Generic(Collection::class, [
                new IntegerType,
                $tCollects,
            ]),
            attributes: [],
        );

        $definition->methods['toArray'] = new ShallowFunctionDefinition(
            type: new FunctionType(
                name: 'toArray',
                arguments: [
                    'resource' => new MixedType,
                ],
                returnType: new ArrayType($tCollects),
            ),
            definingClassName: ResourceCollection::class,
        );
    }
}
