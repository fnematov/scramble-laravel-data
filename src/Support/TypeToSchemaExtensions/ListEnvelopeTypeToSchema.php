<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType as OpenApiArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\BooleanType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\NumberType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType as OpenApiObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type as OpenApiType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\UnknownType;
use Fnematov\ScrambleLaravelData\Support\LaravelData\ListEnvelopes;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

/**
 * The schema of a list envelope declared in `scramble.laravel_data.list_envelopes`: `{<items_key>: [item], <meta_key>: {…}}`.
 */
class ListEnvelopeTypeToSchema extends TypeToSchemaExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType && ListEnvelopes::for($type->name) !== null;
    }

    public function toSchema(Type $type): OpenApiType
    {
        /** @var ObjectType $type */
        $envelope = ListEnvelopes::for($type->name);
        $templates = ListEnvelopes::templateClasses($type);

        if ($envelope === null) {
            return new UnknownType;
        }

        $item = $templates[0] ?? null;
        $properties = [
            $envelope['items_key'] => (new OpenApiArrayType)->setItems(
                $item ? $this->openApiTransformer->transform(new ObjectType($item)) : new OpenApiObjectType,
            ),
        ];

        if ($envelope['meta_key'] !== null) {
            $meta = [];

            foreach ($envelope['meta'] as $key => $definition) {
                if ($metaType = $this->metaType($definition, $templates)) {
                    $meta[$key] = $metaType;
                }
            }

            $properties[$envelope['meta_key']] = OpenApiObjectType::make($meta, array_keys($meta));
        }

        return OpenApiObjectType::make($properties, array_keys($properties));
    }

    public function toResponse(Type $type): Response
    {
        $item = ListEnvelopes::templateClasses($type)[0] ?? null;

        return Response::json(
            200,
            $item ? 'Page of `'.$this->openApiTransformer->context->references->schemas->uniqueName($item).'`' : 'Page of a list',
            $this->toSchema($type),
        );
    }

    /**
     * A `template:N` value the type does not carry is left out of the meta object.
     *
     * @param  list<?string>  $templates
     */
    private function metaType(string $definition, array $templates): ?OpenApiType
    {
        $nullable = str_starts_with($definition, '?');
        $definition = ltrim($definition, '?');

        if (str_starts_with($definition, 'template:') && ($templates[(int) substr($definition, 9)] ?? null) === null) {
            return null;
        }

        $type = str_ends_with($definition, '[]')
            ? (new OpenApiArrayType)->setItems($this->metaType(substr($definition, 0, -2), $templates) ?? new UnknownType)
            : match (true) {
                in_array($definition, ['int', 'integer'], true) => new IntegerType,
                in_array($definition, ['float', 'number'], true) => new NumberType,
                in_array($definition, ['bool', 'boolean'], true) => new BooleanType,
                $definition === 'string' => new StringType,
                str_starts_with($definition, 'template:') && ($class = $templates[(int) substr($definition, 9)] ?? null) !== null => $this->openApiTransformer->transform(new ObjectType($class)),
                class_exists($definition) => $this->openApiTransformer->transform(new ObjectType($definition)),
                default => new UnknownType,
            };

        return $nullable ? $type->nullable(true) : $type;
    }
}
