<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Reflection\ReflectionJsonApiResource;
use Fnematov\ScrambleLaravelData\Support\Generator\ClassBasedReference;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Types as OpenApiType;
use Fnematov\ScrambleLaravelData\Support\Helpers\JsonResourceHelper;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\JsonApiResourceMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayItemType_;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\TypeManagers\JsonApiResourceTypeManager;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

class JsonApiResourceTypeToSchema extends JsonResourceTypeToSchema
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType
            && $type->isInstanceOf(JsonApiResource::class);
    }

    /**
     * @param  ObjectType  $type
     */
    public function toSchema(Type $type): OpenApiType\ObjectType
    {
        $type = app(JsonApiResourceTypeManager::class)->normalizeType($type);

        JsonResourceHelper::reportUnknownModelDiagnostic(
            $this->openApiContext->diagnostics,
            $this->infer->analyzeClass($type->name),
        );

        $reflection = ReflectionJsonApiResource::createForClass($type->name);

        $schema = (new OpenApiType\ObjectType)
            ->addProperty(
                'id',
                $this->openApiTransformer->transform($reflection->getIdType($type)),
            )
            ->addProperty(
                'type',
                $this->openApiTransformer->transform($reflection->getTypeType($type)),
            )
            ->setRequired(['id', 'type']);

        $this->attachAttributes($schema, $reflection);
        $this->attachRelationships($schema, $reflection);
        $this->attachLinks($schema, $reflection);
        $this->attachMeta($schema, $reflection);

        return $schema;
    }

    private function attachAttributes(OpenApiType\ObjectType $schema, ReflectionJsonApiResource $reflection): void
    {
        if (! $attributes = $reflection->getAttributesType()) {
            return;
        }

        /*
         * Due to sparse fields, all attributes are optional by default.
         */
        foreach ($attributes->items as $item) {
            if ($item->value instanceof FunctionType) {
                $item->value = $item->value->getReturnType();
            }

            $item->isOptional = true;
        }

        $schema->addProperty('attributes', $this->openApiTransformer->transform($attributes));
    }

    private function attachRelationships(OpenApiType\ObjectType $schema, ReflectionJsonApiResource $reflection): void
    {
        $relationshipItems = $reflection->getRelationshipItems();

        if (! $relationshipItems) {
            return;
        }

        $items = array_map(function ($relationship) {
            $identifierType = $this->buildRelationshipIdentifierType($this->normalizeType($relationship->resourceType));

            $value = $relationship->isCollection
                ? new KeyedArrayType([new ArrayItemType_('data', new ArrayType($identifierType))])
                : new KeyedArrayType([new ArrayItemType_('data', $identifierType)]);

            return tap(
                new ArrayItemType_($relationship->name, $value, isOptional: true),
                fn (ArrayItemType_ $t) => $t->setAttribute('docNode', $relationship->phpDoc),
            );
        }, $relationshipItems);

        $schema->addProperty('relationships', $this->openApiTransformer->transform(new KeyedArrayType($items)));
    }

    private function attachLinks(OpenApiType\ObjectType $schema, ReflectionJsonApiResource $reflection): void
    {
        if (! $links = $reflection->getLinksType()) {
            return;
        }

        $schema
            ->addProperty('links', $this->openApiTransformer->transform($links))
            ->addRequired(['links']);
    }

    private function attachMeta(OpenApiType\ObjectType $schema, ReflectionJsonApiResource $reflection): void
    {
        if (! $meta = $reflection->getMetaType()) {
            return;
        }

        $schema
            ->addProperty('meta', $this->openApiTransformer->transform($meta))
            ->addRequired(['meta']);
    }

    private function buildRelationshipIdentifierType(Generic $relationshipType): KeyedArrayType
    {
        $reflection = ReflectionJsonApiResource::createForClass($relationshipType->name);

        return new KeyedArrayType([
            new ArrayItemType_('id', $reflection->getIdType($relationshipType)),
            new ArrayItemType_('type', $reflection->getTypeType($relationshipType)),
        ]);
    }

    /**
     * @see JsonApiResourceMethodReturnTypeExtension::getMethodReturnType()
     */
    protected function getResponseType(ObjectType $type): Type
    {
        return ReferenceTypeResolver::getInstance()
            ->resolve(
                new GlobalScope,
                new MethodCallReferenceType($type, 'toResponse', [])
            );
    }

    public function reference(ObjectType $type): ?Reference
    {
        return ClassBasedReference::create('schemas', $type->name, $this->components);
    }
}
