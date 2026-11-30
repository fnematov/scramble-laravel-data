<?php

namespace Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders;

use Fnematov\ScrambleLaravelData\Infer\Contracts\FunctionLikeDefinitionBuilder;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\FunctionLikeDefinition;
use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\MixedType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\StaticReference;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\TypeHelper;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;
use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\ClassMethod;

class FunctionLikeDeclarationAstDefinitionBuilder implements FunctionLikeDefinitionBuilder
{
    public function __construct(
        private FunctionLike $node,
        private ?ClassDefinition $classDefinition = null,
    ) {}

    public function build(): FunctionLikeDefinition
    {
        return new FunctionLikeDefinition(
            $this->buildType(),
            argumentsDefaults: $this->getArgumentDefaults(),
            definingClassName: $this->classDefinition?->name,
            isStatic: $this->node instanceof Node\Stmt\ClassMethod ? $this->node->isStatic() : false,
        );
    }

    private function buildType(): FunctionType
    {
        return new FunctionType(
            $this->getName(),
            arguments: $this->getArgumentTypes(),
            returnType: $this->getReturnType(),
        );
    }

    private function getReturnType(): Type
    {
        if (! $returnType = $this->node->getReturnType()) {
            return new UnknownType;
        }

        $type = TypeHelper::createTypeFromTypeNode($returnType);

        if ($type instanceof ObjectType
            && $type->name === StaticReference::PARENT
            && $this->classDefinition?->parentFqn) {
            return new ObjectType($this->classDefinition->parentFqn);
        }

        return $type;
    }

    /** @return array<string, Type> */
    private function getArgumentTypes(): array
    {
        return collect($this->node->getParams())
            ->mapWithKeys(function (Node\Param $param) {
                if (! $param->var instanceof Node\Expr\Variable || ! is_string($param->var->name)) {
                    return [];
                }

                $type = $param->type
                    ? TypeHelper::createTypeFromTypeNode($param->type)
                    : new MixedType;

                return [$param->var->name => $type];
            })
            ->all();
    }

    /** @return array<string, Type> */
    private function getArgumentDefaults(): array
    {
        return collect($this->node->getParams())
            ->mapWithKeys(function (Node\Param $param) {
                if (! $param->default) {
                    return [];
                }

                if (! $param->var instanceof Node\Expr\Variable || ! is_string($param->var->name)) {
                    return [];
                }

                return [
                    $param->var->name => (new GlobalScope)->getType($param->default),
                ];
            })
            ->filter()
            ->all();
    }

    private function getName(): string
    {
        if ($this->node instanceof ClassMethod || $this->node instanceof Node\Stmt\Function_) {
            return $this->node->name->name;
        }

        return '{anonymous}';
    }
}
