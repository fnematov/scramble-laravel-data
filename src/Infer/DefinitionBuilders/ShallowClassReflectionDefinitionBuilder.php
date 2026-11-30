<?php

namespace Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders;

use Fnematov\ScrambleLaravelData\Infer\Context;
use Fnematov\ScrambleLaravelData\Infer\Contracts\ClassDefinitionBuilder;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\ShallowClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\ClassDefinitionCreatedEvent;
use Fnematov\ScrambleLaravelData\Infer\Scope\Index;
use Fnematov\ScrambleLaravelData\Infer\Services\FileNameResolver;
use Fnematov\ScrambleLaravelData\PhpDoc\PhpDocTypeHelper;
use Fnematov\ScrambleLaravelData\Support\PhpDoc;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\TemplateTagValueNode;
use ReflectionClass;

class ShallowClassReflectionDefinitionBuilder implements ClassDefinitionBuilder
{
    use BuildsEnumDefinition;

    /**
     * @param  ReflectionClass<object>  $reflection
     */
    public function __construct(
        private Index $index,
        private ReflectionClass $reflection
    ) {}

    public function build(): ClassDefinition
    {
        $parentName = ($this->reflection->getParentClass() ?: null)?->name;

        $parentDefinition = $parentName ? $this->index->getClass($parentName) : null;

        $classPhpDoc = (($comment = $this->reflection->getDocComment()) && ($path = $this->reflection->getFileName()))
            ? PhpDoc::parse($comment, FileNameResolver::createForFile($path))
            : new PhpDocNode([]);

        $classTemplates = collect($classPhpDoc->getTemplateTagValues())
            ->merge($classPhpDoc->getTemplateTagValues('@template-covariant'))
            ->values()
            ->map(fn (TemplateTagValueNode $n) => new TemplateType(
                name: $n->name,
                is: $n->bound ? PhpDocTypeHelper::toType($n->bound) : null,
            ))
            ->keyBy('name');

        /*
         * @todo consider more advanced cloning implementation.
         * Currently just cloning property definition feels alright as only its `defaultType` may change.
         */
        $classDefinition = new ShallowClassDefinition(
            name: $this->reflection->name,
            templateTypes: $parentDefinition?->propagatesTemplates()
                ? array_merge($classTemplates->values()->all(), $parentDefinition->templateTypes)
                : $classTemplates->values()->all(),
            properties: array_map(fn ($pd) => clone $pd, $parentDefinition?->properties ?: []),
            methods: $parentDefinition?->methods ?: [],
            parentFqn: $parentName,
        );
        $classDefinition->propagatesTemplates($parentDefinition?->propagatesTemplates() ?? false);

        $this->buildEnumDefinition($this->reflection, $classDefinition);

        $classDefinition->setIndex($this->index);

        Context::getInstance()->extensionsBroker->afterClassDefinitionCreated(new ClassDefinitionCreatedEvent($classDefinition->name, $classDefinition));

        return $classDefinition;
    }
}
