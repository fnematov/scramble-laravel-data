<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType as OpenApiArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\BooleanType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType as OpenApiObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type as OpenApiType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Spatie\LaravelData\CursorPaginatedDataCollection;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\PaginatedDataCollection;

/**
 * DataCollection, PaginatedDataCollection and CursorPaginatedDataCollection of a Data class, in the shape
 * laravel-data's TransformedDataCollectableResolver sends them.
 */
class LaravelDataCollectionTypeToSchema extends TypeToSchemaExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof Generic
            && ($type->isInstanceOf(DataCollection::class)
                || $type->isInstanceOf(PaginatedDataCollection::class)
                || $type->isInstanceOf(CursorPaginatedDataCollection::class))
            && $this->itemClass($type) !== null;
    }

    /**
     * @param  Generic  $type
     */
    public function toSchema(Type $type): OpenApiType
    {
        $items = (new OpenApiArrayType)->setItems(
            $this->openApiTransformer->transform(new ObjectType($this->itemClass($type) ?? Data::class)),
        );

        if ($type->isInstanceOf(DataCollection::class)) {
            return $items;
        }

        return self::paginatedEnvelope(
            $items,
            LaravelDataTypeToSchema::globalWrapKey() ?? 'data',
            $type->isInstanceOf(CursorPaginatedDataCollection::class),
        );
    }

    /**
     * @param  Generic  $type
     */
    public function toResponse(Type $type): Response
    {
        $schema = $this->toSchema($type);

        // A DataCollection is wrapped by the global key only; a paginated one carries its key inside the envelope.
        if ($type->isInstanceOf(DataCollection::class) && ($wrapKey = LaravelDataTypeToSchema::globalWrapKey())) {
            $schema = (new OpenApiObjectType)->addProperty($wrapKey, $schema)->setRequired([$wrapKey]);
        }

        $response = Response::make(200)
            ->setDescription('Collection of `'.class_basename($this->itemClass($type) ?? Data::class).'`')
            ->setContent('application/json', Schema::fromType($schema));

        $response->setAttribute('laravelDataPartials', $this->itemClass($type));

        return $response;
    }

    public static function paginatedEnvelope(OpenApiArrayType $items, string $dataKey, bool $cursor): OpenApiObjectType
    {
        $meta = $cursor
            ? self::object([
                'path' => new StringType,
                'per_page' => new IntegerType,
                'next_cursor' => (new StringType)->nullable(true),
                'next_page_url' => (new StringType)->nullable(true),
                'prev_cursor' => (new StringType)->nullable(true),
                'prev_page_url' => (new StringType)->nullable(true),
            ])
            : self::object([
                'current_page' => new IntegerType,
                'first_page_url' => new StringType,
                'from' => (new IntegerType)->nullable(true),
                'last_page' => new IntegerType,
                'last_page_url' => new StringType,
                'next_page_url' => (new StringType)->nullable(true),
                'path' => new StringType,
                'per_page' => new IntegerType,
                'prev_page_url' => (new StringType)->nullable(true),
                'to' => (new IntegerType)->nullable(true),
                'total' => new IntegerType,
            ]);

        $link = self::object([
            'url' => (new StringType)->nullable(true),
            'label' => new StringType,
            'active' => new BooleanType,
        ]);

        return self::object([
            $dataKey => $items,
            'links' => (new OpenApiArrayType)->setItems($link),
            'meta' => $meta,
        ]);
    }

    /**
     * @param  array<string, OpenApiType>  $properties
     */
    private static function object(array $properties): OpenApiObjectType
    {
        $object = new OpenApiObjectType;

        foreach ($properties as $name => $property) {
            $object->addProperty($name, $property);
        }

        return $object->setRequired(array_keys($properties));
    }

    private function itemClass(Generic $type): ?string
    {
        $item = $type->templateTypes[1] ?? $type->templateTypes[0] ?? null;

        return $item instanceof ObjectType && is_a($item->name, Data::class, true) ? $item->name : null;
    }
}
