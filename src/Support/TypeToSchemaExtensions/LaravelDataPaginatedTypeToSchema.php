<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType as OpenApiArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\BooleanType as OpenApiBooleanType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\IntegerType as OpenApiIntegerType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType as OpenApiObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type as OpenApiType;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\LaravelData\DataPaginatedResponse;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\GenericClassStringType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Spatie\LaravelData\Data;

class LaravelDataPaginatedTypeToSchema extends TypeToSchemaExtension
{
    protected OpenApiContext $openApiContext;

    public function __construct(
        Infer $infer,
        TypeTransformer $openApiTransformer,
        Components $components,
        OpenApiContext $openApiContext,
    ) {
        parent::__construct($infer, $openApiTransformer, $components);
        $this->openApiContext = $openApiContext;
    }

    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType
            && $type->isInstanceOf(DataPaginatedResponse::class);
    }

    public function toSchema(Type $type): OpenApiType
    {
        $itemsSchema = $this->resolveItemsSchema($type);

        return (new OpenApiObjectType)
            ->addProperty('items', (new OpenApiArrayType)->setItems($itemsSchema))
            ->addProperty('totalCount', new OpenApiIntegerType)
            ->addProperty('totalPages', new OpenApiIntegerType)
            ->addProperty('currentPage', new OpenApiIntegerType)
            ->addProperty('perPage', new OpenApiIntegerType)
            ->addProperty('hasMorePages', new OpenApiBooleanType)
            ->setRequired(['items', 'totalCount', 'totalPages', 'currentPage', 'perPage', 'hasMorePages']);
    }

    public function toResponse(Type $type): Response
    {
        $dataClassName = $this->resolveDataClassName($type);
        $description = $dataClassName
            ? 'Paginated set of `'.$this->openApiContext->references->schemas->uniqueName($dataClassName).'`'
            : 'Paginated set';

        return Response::make(200)
            ->setDescription($description)
            ->setContent('application/json', Schema::fromType($this->toSchema($type)));
    }

    private function resolveItemsSchema(Type $type): OpenApiType
    {
        $dataClassName = $this->resolveDataClassName($type);

        if (! $dataClassName) {
            return new OpenApiObjectType;
        }

        return $this->openApiTransformer->transform(new ObjectType($dataClassName));
    }

    private function resolveDataClassName(Type $type): ?string
    {
        if ($type instanceof Generic && ! empty($type->templateTypes)) {
            foreach ($type->templateTypes as $templateType) {
                if ($templateType instanceof GenericClassStringType && $templateType->type instanceof ObjectType) {
                    $className = $templateType->type->name;

                    if (class_exists($className) && is_subclass_of($className, Data::class)) {
                        return $className;
                    }
                }

                if ($templateType instanceof ObjectType && is_subclass_of($templateType->name, Data::class)) {
                    return $templateType->name;
                }
            }
        }

        $toArrayType = ReferenceTypeResolver::getInstance()->resolve(
            new GlobalScope,
            new MethodCallReferenceType($type, 'toArray', []),
        );

        if ($toArrayType instanceof \Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType) {
            foreach ($toArrayType->items as $item) {
                if ($item->key === 'items' && $item->value instanceof \Fnematov\ScrambleLaravelData\Support\Type\ArrayType) {
                    $innerType = $item->value->value ?? null;

                    if ($innerType instanceof ObjectType && is_subclass_of($innerType->name, Data::class)) {
                        return $innerType->name;
                    }
                }
            }
        }

        return null;
    }
}
