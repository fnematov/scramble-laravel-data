<?php

namespace Fnematov\ScrambleLaravelData\Support\LaravelData;

use Fnematov\ScrambleLaravelData\Support\Generator\Combined\AnyOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\OneOf;
use Fnematov\ScrambleLaravelData\Support\Generator\MissingValue;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\BooleanType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\NumberType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\UnknownType;

/**
 * An example value for a schema, built from what the schema already says: a declared example (`@example`), the
 * default, the first enum case, a component's own example, the format, else a placeholder of the type. A string
 * with a `pattern` or a binary one, `mixed` and a self-reference have none, and an object leaves such keys out.
 */
final class SchemaExample
{
    private const FORMATS = [
        'date' => '2024-01-31',
        'date-time' => '2024-01-31T12:00:00Z',
        'time' => '12:00:00',
        'email' => 'user@example.com',
        'uri' => 'https://example.com',
        'url' => 'https://example.com',
        'uuid' => '3fa85f64-5717-4562-b3fc-2c963f66afa6',
        'ulid' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        'ipv4' => '192.0.2.1',
        'ipv6' => '2001:db8::1',
        'hostname' => 'example.com',
    ];

    private const NONE = "\0none";

    /**
     * @param  list<string>  $visiting  components on the way here, so a cycle stops
     */
    public static function of(Type $type, array $visiting = []): mixed
    {
        $declared = self::declared($type);

        if ($declared !== self::NONE) {
            return $declared;
        }

        return match (true) {
            $type instanceof UnknownType => self::NONE,
            $type instanceof Reference => self::ofReference($type, $visiting),
            $type instanceof AnyOf, $type instanceof OneOf => self::ofFirst($type, $visiting),
            $type instanceof ObjectType => self::ofObject($type, $visiting),
            $type instanceof ArrayType => self::ofArray($type, $visiting),
            $type instanceof StringType => self::ofString($type),
            $type instanceof IntegerType => self::ofNumber($type, 1),
            $type instanceof NumberType => self::ofNumber($type, 1.5),
            $type instanceof BooleanType => true,
            default => self::NONE,
        };
    }

    /**
     * The example of a Data component: an object of its properties' examples, or null when none can be built.
     *
     * @return array<string, mixed>|null
     */
    public static function forComponent(ObjectType $type): ?array
    {
        $example = self::ofObject($type, []);

        return is_array($example) ? $example : null;
    }

    public static function exists(mixed $example): bool
    {
        return $example !== self::NONE;
    }

    private static function declared(Type $type): mixed
    {
        if ($type instanceof Reference) {
            return self::NONE;
        }

        foreach ($type->examples as $example) {
            if (! $example instanceof MissingValue) {
                return $example;
            }
        }

        if ($type->default !== null && ! $type->default instanceof MissingValue) {
            return $type->default;
        }

        foreach ($type->enum as $case) {
            if ($case !== null) {
                return $case;
            }
        }

        return self::NONE;
    }

    /**
     * @param  list<string>  $visiting
     */
    private static function ofReference(Reference $reference, array $visiting): mixed
    {
        $key = $reference->getUri();

        if (in_array($key, $visiting, true)) {
            return self::NONE;
        }

        try {
            $schema = $reference->resolve();
        } catch (\Throwable) {
            return self::NONE;
        }

        $type = $schema instanceof Schema ? $schema->type : ($schema instanceof Type ? $schema : null);

        return $type ? self::of($type, [...$visiting, $key]) : self::NONE;
    }

    /**
     * @param  list<string>  $visiting
     */
    private static function ofFirst(AnyOf|OneOf $type, array $visiting): mixed
    {
        /** @var array<mixed> $items */
        $items = $type->items;

        foreach ($items as $item) {
            if ($item instanceof Type && self::exists($example = self::of($item, $visiting))) {
                return $example;
            }
        }

        return self::NONE;
    }

    /**
     * @param  list<string>  $visiting
     * @return array<string, mixed>|string
     */
    private static function ofObject(ObjectType $type, array $visiting): array|string
    {
        $example = [];

        foreach ($type->properties as $name => $property) {
            if ($property !== null && self::exists($value = self::of($property, $visiting))) {
                $example[$name] = $value;
            }
        }

        if ($example === [] && $type->additionalProperties instanceof Type && self::exists($value = self::of($type->additionalProperties, $visiting))) {
            $example['key'] = $value;
        }

        // An empty object would serialise as a list.
        return $example === [] ? self::NONE : $example;
    }

    /**
     * @param  list<string>  $visiting
     */
    private static function ofArray(ArrayType $type, array $visiting): mixed
    {
        $items = self::of($type->items, $visiting);

        return self::exists($items) ? [$items] : [];
    }

    private static function ofString(StringType $type): mixed
    {
        if ($type->pattern !== null || $type->format === 'binary') {
            return self::NONE;
        }

        if (isset(self::FORMATS[$type->format])) {
            return self::FORMATS[$type->format];
        }

        $length = max(is_numeric($type->min) ? (int) $type->min : 0, 6);
        $length = is_numeric($type->max) ? min($length, (int) $type->max) : $length;

        return substr(str_repeat('string', (int) ceil(max($length, 1) / 6)), 0, max($length, 1));
    }

    private static function ofNumber(NumberType $type, int|float $fallback): int|float
    {
        $value = is_numeric($type->min) ? $type->min + 0 : $fallback;

        if (is_numeric($type->max) && $value > $type->max) {
            $value = $type->max + 0;
        }

        return $type instanceof IntegerType ? (int) $value : $value;
    }
}
