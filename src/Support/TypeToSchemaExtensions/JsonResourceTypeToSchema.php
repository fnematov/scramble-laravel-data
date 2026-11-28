<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\Generator\ClassBasedReference;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\AllOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType as OpenApiObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type as OpenApiType;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\Helpers\JsonResourceHelper;
use Fnematov\ScrambleLaravelData\Support\JsonResource\JsonResourceVariantMatcher;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayItemType_;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Http\Resources\Json\ResourceResponse;

class JsonResourceTypeToSchema extends TypeToSchemaExtension
{
    use FlattensMergeValues;
    use MergesOpenApiObjects;

    private JsonResourceVariantMatcher $variantMatcher;

    public function __construct(
        Infer $infer,
        TypeTransformer $openApiTransformer,
        Components $components,
        protected OpenApiContext $openApiContext,
    ) {
        parent::__construct($infer, $openApiTransformer, $components);

        $this->variantMatcher = new JsonResourceVariantMatcher(
            $infer->index,
            $openApiContext->config->eagerLoadAnalysis(),
        );
    }

    public function shouldHandle(Type $type)
    {
        return $type instanceof ObjectType
            && $type->isInstanceOf(JsonResource::class)
            && ! $type->isInstanceOf(ResourceCollection::class);
    }

    /**
     * @param  ObjectType  $type
     */
    public function toSchema(Type $type)
    {
        $type = $this->normalizeType($type);

        JsonResourceHelper::reportUnknownModelDiagnostic(
            $this->openApiContext->diagnostics,
            $this->infer->analyzeClass($type->name),
        );

        $array = ReferenceTypeResolver::getInstance()->resolve(
            new GlobalScope,
            new MethodCallReferenceType($type, 'toArray', arguments: []),
        );

        if (! $array instanceof KeyedArrayType) {
            return $this->openApiTransformer->getOrCreateSchemaReference(
                $this->defaultReference($type),
                fn () => $this->openApiTransformer->transform($array),
            );
        }

        $variant = $this->variantMatcher->match($type);

        $reference = $this->openApiTransformer->getOrCreateSchemaReference(
            $variant->isAnonymous() ? $this->defaultReference($type) : $variant->reference($this->components),
            fn () => $this->openApiTransformer->transform($this->flatten($variant->filterReferencableFields($array))),
        );

        $loadedFields = $variant->filterLoadedFields($array);

        return $this->allOf([
            $reference,
            $this->loadedFieldsOverlay($variant->isAnonymous(), $loadedFields),
        ]);
    }

    private function loadedFieldsOverlay(bool $isAnonymous, KeyedArrayType $loadedFields): ?OpenApiType
    {
        if (! count($loadedFields->items)) {
            return null;
        }

        $flattened = $this->flatten($loadedFields);

        if (! $isAnonymous) {
            return $this->openApiTransformer->transform($flattened);
        }

        $required = collect($flattened->items)
            ->map(fn (ArrayItemType_ $item) => $item->key)
            ->filter(fn ($key) => is_string($key) && $key !== '')
            ->values()
            ->all();

        if (! $required) {
            return null;
        }

        return (new OpenApiObjectType)->setRequired($required);
    }

    /**
     * @param  ObjectType  $type
     */
    public function toResponse(Type $type)
    {
        return $this->openApiTransformer->toResponse(
            $this->getResponseType($type)
        );
    }

    protected function normalizeType(ObjectType $type): Generic
    {
        return $type instanceof Generic ? $type : new Generic($type->name, [new \Fnematov\ScrambleLaravelData\Support\Type\UnknownType]);
    }

    protected function getResponseType(ObjectType $type): Type
    {
        return new Generic(ResourceResponse::class, [$type]);
    }

    protected function defaultReference(ObjectType $type): ?Reference
    {
        return ClassBasedReference::create('schemas', $type->name, $this->components);
    }

    private function flatten(KeyedArrayType $type): KeyedArrayType
    {
        $type->items = $this->flattenMergeValues($type->items);
        $type->isList = KeyedArrayType::checkIsList($type->items);

        return $type;
    }

    /**
     * @param  list<OpenApiType|null>  $jsonSchemas
     */
    private function allOf(array $jsonSchemas): OpenApiType
    {
        $jsonSchemas = array_values(array_filter($jsonSchemas));

        if (count($jsonSchemas) === 1) {
            return $jsonSchemas[0];
        }

        return (new AllOf)->setItems($jsonSchemas);
    }
}
