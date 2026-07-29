<?php

namespace Fnematov\ScrambleLaravelData\Infer\Analyzer;

use Fnematov\ScrambleLaravelData\Infer\Context;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Reflector\PropertyReflector;
use Fnematov\ScrambleLaravelData\Infer\Scope\Index;
use Fnematov\ScrambleLaravelData\Infer\Scope\NodeTypesResolver;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Infer\Scope\ScopeContext;
use Fnematov\ScrambleLaravelData\Infer\Services\FileNameResolver;
use Fnematov\ScrambleLaravelData\Infer\TypeInferer;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\TypeHelper;
use Illuminate\Support\Arr;
use PhpParser\Node\PropertyItem;
use PhpParser\NodeTraverser;
use ReflectionProperty;

class PropertyAnalyzer
{
    public function __construct(private ReflectionProperty $reflectionProperty) {}

    public static function from(ReflectionProperty $reflectionProperty): self
    {
        return new self($reflectionProperty);
    }

    public function getDefaultType(): ?Type
    {
        if (! $this->reflectionProperty->hasDefaultValue()) {
            return null;
        }

        if ($astType = $this->getDefaultTypeFromAst()) {
            return $astType;
        }

        return TypeHelper::createTypeFromValue($this->reflectionProperty->getDefaultValue());
    }

    private function getDefaultTypeFromAst(): ?Type
    {
        $reflector = PropertyReflector::make($this->reflectionProperty->getDeclaringClass()->name, $this->reflectionProperty->name);

        $astNode = $reflector->getAstNode();
        if (! $astNode) {
            return null;
        }

        $propertyItem = collect($astNode->props)->first(fn (PropertyItem $p) => $p->name->name === $this->reflectionProperty->name);
        if (! $propertyItem instanceof PropertyItem) {
            return null;
        }

        $index = app(Index::class);
        $traverser = new NodeTraverser;
        $nameResolver = new FileNameResolver($reflector->getClassReflector()->getNameContext());
        $traverser->addVisitor($inferer = new TypeInferer(
            $index,
            $nameResolver,
            $scope = new Scope($index, new NodeTypesResolver, new ScopeContext(new ClassDefinition($this->reflectionProperty->getDeclaringClass()->name)), $nameResolver),
            Context::getInstance()->extensionsBroker->extensions,
        ));
        $traverser->traverse(Arr::wrap($propertyItem));

        if (! $propertyItem->default) {
            return null;
        }

        return $scope->getType($propertyItem->default);
    }
}
