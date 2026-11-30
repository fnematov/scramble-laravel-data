<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\AutoResolvingArgumentTypeBag;
use Fnematov\ScrambleLaravelData\Infer\Contracts\ArgumentTypeBag;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\MethodCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\PropertyFetchEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\StaticMethodCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\MethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Infer\Extensions\PropertyTypeExtension;
use Fnematov\ScrambleLaravelData\Infer\Extensions\StaticMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Support\Helpers\JsonResourceHelper;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayItemType_;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\BooleanType;
use Fnematov\ScrambleLaravelData\Support\Type\FloatType;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralBooleanType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\NullType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\NewCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\PropertyFetchReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\StringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\Union;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;
use Fnematov\ScrambleLaravelData\Support\TypeManagers\ResourceCollectionTypeManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Http\Resources\Json\ResourceResponse;
use Illuminate\Http\Resources\MergeValue;
use Illuminate\Http\Resources\MissingValue;

class JsonResourceExtension implements MethodReturnTypeExtension, PropertyTypeExtension, StaticMethodReturnTypeExtension
{
    public function shouldHandle(ObjectType|string $type): bool
    {
        if (is_string($type)) {
            return is_a($type, JsonResource::class, true);
        }

        return $type->isInstanceOf(JsonResource::class);
    }

    public function getMethodReturnType(MethodCallEvent $event): ?Type
    {
        return match ($event->name) {
            'toArray' => $event->methodDefiningClassName === JsonResource::class
                ? $this->getModelMethodReturn($event->getInstance()->name, 'toArray', $event->arguments, $event->scope)
                : null,

            'response', 'toResponse' => new Generic(JsonResponse::class, [
                $event->getInstance()->isInstanceOf(ResourceCollection::class)
                    ? ResourceCollectionTypeManager::make($event->getInstance())->getResponseType()
                    : new Generic(ResourceResponse::class, [$event->getInstance()]),
                new UnknownType,
                new ArrayType,
            ]),

            /** @see JsonResource::whenLoaded() */
            'whenLoaded' => $this->tagConditionalRelation(
                $event->getArg('relationship', 0),
                count($event->arguments) === 1
                    ? Union::wrap([
                        $this->getModelPropertyType(
                            $event->getDefinition(),
                            $event->getArg('attribute', 0)->value ?? '',
                            $event->scope
                        ),
                        new ObjectType(MissingValue::class),
                    ])
                    : Union::wrap([
                        $this->value($event->getArg('value', 1)),
                        $this->value($event->getArg('default', 2, new ObjectType(MissingValue::class))),
                    ]),
            ),

            'when' => $this->tagFromCondition(
                $event->getArg('condition', 0),
                Union::wrap([
                    $this->value($event->getArg('value', 1)),
                    $this->value($event->getArg('default', 2, new ObjectType(MissingValue::class))),
                ]),
            ),

            'unless', 'whenPivotLoaded' => Union::wrap([
                $this->value($event->getArg('value', 1)),
                $this->value($event->getArg('default', 2, new ObjectType(MissingValue::class))),
            ]),

            'merge' => new Generic(MergeValue::class, [
                new LiteralBooleanType(true),
                $this->value($event->getArg('value', 0)),
            ]),

            'mergeWhen' => $this->tagFromCondition(
                $event->getArg('condition', 0),
                new Generic(MergeValue::class, [
                    new BooleanType,
                    $this->value($event->getArg('value', 1)),
                ]),
            ),

            'mergeUnless' => new Generic(MergeValue::class, [
                new BooleanType,
                $this->value($event->getArg('value', 1)),
            ]),

            'whenHas', 'whenAppended' => count($event->arguments) === 1
                ? Union::wrap([$this->getModelPropertyType(
                    $event->getDefinition(),
                    $event->getArg('attribute', 0)->value ?? '',
                    $event->scope
                ), new ObjectType(MissingValue::class)])
                : Union::wrap([
                    ($valueType = $event->getArg('value', 1, new NullType)) instanceof NullType
                        ? $this->getModelPropertyType(
                            $event->getDefinition(),
                            $event->getArg('attribute', 0)->value ?? '',
                            $event->scope
                        )
                        : $this->value($valueType),
                    $this->value($event->getArg('default', 2, new ObjectType(MissingValue::class))),
                ]),

            'whenNotNull' => Union::wrap([
                $this->value($this->removeNullFromUnion($event->getArg('value', 0))),
                $this->value($event->getArg('default', 1, new ObjectType(MissingValue::class))),
            ]),

            'whenNull' => Union::wrap([
                new NullType,
                $this->value($event->getArg('default', 1, new ObjectType(MissingValue::class))),
            ]),

            'whenAggregated' => count($event->arguments) <= 3
                ? Union::wrap([
                    match ($event->getArg('aggregate', 2)?->value ?? '') { // @phpstan-ignore property.notFound
                        'count' => new IntegerType,
                        'avg', 'sum' => new FloatType,
                        default => new StringType,
                    },
                    $this->value($event->getArg('default', 4, new ObjectType(MissingValue::class))),
                ])
                : Union::wrap([
                    $this->value($event->getArg('value', 3)),
                    $this->value($event->getArg('default', 4, new ObjectType(MissingValue::class))),
                ]),

            'whenExistsLoaded' => count($event->arguments) === 1
                ? Union::wrap([new BooleanType, new ObjectType(MissingValue::class)])
                : Union::wrap([
                    $this->value($event->getArg('value', 1)),
                    $this->value($event->getArg('default', 2, new ObjectType(MissingValue::class))),
                ]),

            'whenPivotLoadedAs' => Union::wrap([
                $this->value($event->getArg('value', 2)),
                $this->value($event->getArg('default', 3, new ObjectType(MissingValue::class))),
            ]),

            'hasPivotLoaded', 'hasPivotLoadedAs' => new BooleanType,

            'whenCounted' => count($event->arguments) === 1
                ? Union::wrap([new IntegerType, new ObjectType(MissingValue::class)])
                : Union::wrap([
                    $this->value($event->getArg('value', 1)),
                    $this->value($event->getArg('default', 2, new ObjectType(MissingValue::class))),
                ]),

            'attributes' => $this->getAttributesMethodReturnType($event),

            default => ! $event->getDefinition() || $event->getDefinition()->hasMethodDefinition($event->name)
                ? null
                : $this->proxyMethodCallToModel($event),
        };
    }

    public function getStaticMethodReturnType(StaticMethodCallEvent $event): ?Type
    {
        return match ($event->getName()) {
            'make' => ReferenceTypeResolver::getInstance()
                ->resolve(
                    $event->scope,
                    new NewCallReferenceType($event->getCallee(), $event->arguments instanceof AutoResolvingArgumentTypeBag ? $event->arguments->allUnresolved() : $event->arguments->all()),
                ),
            default => null,
        };
    }

    public function getPropertyType(PropertyFetchEvent $event): ?Type
    {
        return match ($event->name) {
            'resource' => JsonResourceHelper::modelType($event->getDefinition()),
            default => ! $event->getDefinition() || $event->getDefinition()->hasPropertyDefinition($event->name)
                ? null
                : $this->getModelPropertyType($event->getDefinition(), $event->name, $event->scope),
        };
    }

    private function tagConditionalRelation(Type $relationshipType, Type $typeToTag): Type
    {
        if (! $relationshipType instanceof LiteralStringType) {
            return $typeToTag;
        }

        $typeToTag->setAttribute('conditionalRelation', $relationshipType->getValue());

        return $typeToTag;
    }

    private function tagFromCondition(Type $condition, Type $typeToTag): Type
    {
        if ($relation = $condition->getAttribute('conditionalRelation')) {
            $typeToTag->setAttribute('conditionalRelation', $relation);
        }

        return $typeToTag;
    }

    private function getModelPropertyType(ClassDefinition $jsonResourceDefinition, string $name, Scope $scope): Type
    {
        return ReferenceTypeResolver::getInstance()->resolve(
            $scope,
            new PropertyFetchReferenceType(
                JsonResourceHelper::modelType($jsonResourceDefinition),
                $name,
            ),
        );
    }

    private function proxyMethodCallToModel(MethodCallEvent $event): Type
    {
        return $this->getModelMethodReturn($event->getInstance()->name, $event->name, $event->arguments, $event->scope);
    }

    private function getModelMethodReturn(string $resourceClassName, string $methodName, ArgumentTypeBag $arguments, Scope $scope): Type
    {
        $modelType = JsonResourceHelper::modelType($scope->index->getClass($resourceClassName));

        $argumentsList = $arguments instanceof AutoResolvingArgumentTypeBag
            ? $arguments->allUnresolved()
            : $arguments->all();

        return ReferenceTypeResolver::getInstance()->resolve(
            $scope,
            new MethodCallReferenceType($modelType, $methodName, arguments: $argumentsList),
        );
    }

    private function value(Type $type): Type
    {
        return $type instanceof FunctionType ? $type->getReturnType() : $type;
    }

    private function removeNullFromUnion(Type $type): Type
    {
        $type = Union::wrap(
            ReferenceTypeResolver::getInstance()->resolve(new GlobalScope, $type)
        );

        $types = $type instanceof Union ? $type->types : [$type];

        return Union::wrap(
            collect($types)->filter(fn ($t) => ! $t instanceof NullType)->values()->all()
        );
    }

    private function getAttributesMethodReturnType(MethodCallEvent $event): Generic
    {
        $argument = $event->getArg('attributes', 0);

        $value = $argument instanceof KeyedArrayType
            ? collect($argument->items)->map(fn (ArrayItemType_ $t) => $t->value instanceof LiteralStringType ? $t->value->value : null)->filter()->values()->all()
            : ($argument instanceof LiteralStringType ? $argument->value : []);

        $modelToArrayReturn = $this->getModelMethodReturn($event->getInstance()->name, 'toArray', $event->arguments, $event->scope);

        if (! $modelToArrayReturn instanceof KeyedArrayType) {
            return new Generic(MergeValue::class, [
                new LiteralBooleanType(true),
                new KeyedArrayType([]),
            ]);
        }

        return new Generic(MergeValue::class, [
            new LiteralBooleanType(true),
            new KeyedArrayType(
                collect($modelToArrayReturn->items)
                    ->filter(fn (ArrayItemType_ $t) => in_array($t->key, $value))
                    ->values()
                    ->all()
            ),
        ]);
    }
}
