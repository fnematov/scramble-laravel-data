<?php

namespace Fnematov\ScrambleLaravelData\Support\Examples;

use DateTimeImmutable;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\AllOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\AnyOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\OneOf;
use Fnematov\ScrambleLaravelData\Support\Generator\MissingValue;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\BooleanType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\NullType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\NumberType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;

/**
 * Whether a value satisfies a schema node: its type, const, enum, format, pattern, length, range and, for objects
 * and arrays, the nodes beneath. A provider's example that fails here is dropped, so a wrong guess never ships.
 */
final class ExampleValidator
{
    private const DEPTH = 16;

    public static function satisfies(Type $type, mixed $value, int $depth = 0): bool
    {
        if ($depth > self::DEPTH) {
            return true;
        }

        if ($type instanceof Reference) {
            return self::satisfiesReference($type, $value, $depth);
        }

        if ($value === null) {
            return $type->nullable || $type instanceof NullType || self::combinedAccepts($type, null, $depth);
        }

        if (! $type->const instanceof MissingValue && $type->const !== $value) {
            return false;
        }

        if ($type->enum !== [] && ! in_array($value, $type->enum, true)) {
            return false;
        }

        return match (true) {
            $type instanceof AnyOf, $type instanceof OneOf => self::combinedAccepts($type, $value, $depth),
            $type instanceof AllOf => self::allAccept($type, $value, $depth),
            $type instanceof StringType => is_string($value) && self::stringFits($type, $value),
            $type instanceof IntegerType => is_int($value) && self::numberFits($type, $value),
            $type instanceof NumberType => (is_int($value) || is_float($value)) && self::numberFits($type, $value),
            $type instanceof BooleanType => is_bool($value),
            $type instanceof NullType => false,
            $type instanceof ArrayType => self::arrayFits($type, $value, $depth),
            $type instanceof ObjectType => self::objectFits($type, $value, $depth),
            default => true,
        };
    }

    private static function satisfiesReference(Reference $reference, mixed $value, int $depth): bool
    {
        try {
            $resolved = $reference->resolve();
        } catch (\Throwable) {
            return true;
        }

        $type = $resolved instanceof Schema ? $resolved->type : $resolved;

        return ! $type instanceof Type || self::satisfies($type, $value, $depth + 1);
    }

    private static function combinedAccepts(Type $type, mixed $value, int $depth): bool
    {
        if (! $type instanceof AnyOf && ! $type instanceof OneOf) {
            return false;
        }

        foreach ($type->items as $item) {
            if (self::satisfies($item, $value, $depth + 1)) {
                return true;
            }
        }

        return false;
    }

    private static function allAccept(AllOf $type, mixed $value, int $depth): bool
    {
        foreach ($type->items as $item) {
            if (! self::satisfies($item, $value, $depth + 1)) {
                return false;
            }
        }

        return true;
    }

    private static function stringFits(StringType $type, string $value): bool
    {
        $length = mb_strlen($value);

        if ((is_numeric($type->min) && $length < $type->min) || (is_numeric($type->max) && $length > $type->max)) {
            return false;
        }

        if ($type->pattern !== null && ! self::matchesPattern($type->pattern, $value)) {
            return false;
        }

        return self::formatFits($type->format, $value);
    }

    private static function matchesPattern(string $pattern, string $value): bool
    {
        $result = @preg_match('/'.str_replace('/', '\/', $pattern).'/u', $value);

        return $result === 1;
    }

    private static function formatFits(string $format, string $value): bool
    {
        return match ($format) {
            'binary' => false,
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'uri', 'url' => filter_var($value, FILTER_VALIDATE_URL) !== false,
            'uuid' => (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value),
            'date' => self::isDate('!Y-m-d', $value),
            'time' => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value),
            'date-time' => (bool) preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/', $value)
                && self::isDate('!Y-m-d', substr($value, 0, 10)),
            'ipv4' => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false,
            'ipv6' => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false,
            default => true,
        };
    }

    private static function isDate(string $format, string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat($format, $value);

        return $date !== false && $date->format(ltrim($format, '!')) === $value;
    }

    private static function numberFits(NumberType $type, int|float $value): bool
    {
        return ! ((is_numeric($type->min) && $value < $type->min) || (is_numeric($type->max) && $value > $type->max));
    }

    private static function arrayFits(ArrayType $type, mixed $value, int $depth): bool
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return false;
        }

        if ((is_numeric($type->minItems) && count($value) < $type->minItems) || (is_numeric($type->maxItems) && count($value) > $type->maxItems)) {
            return false;
        }

        foreach ($value as $item) {
            if (! self::satisfies($type->items, $item, $depth + 1)) {
                return false;
            }
        }

        return true;
    }

    private static function objectFits(ObjectType $type, mixed $value, int $depth): bool
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            return false;
        }

        foreach ($type->required as $name) {
            if (! array_key_exists($name, $value)) {
                return false;
            }
        }

        foreach ($value as $name => $item) {
            $property = $type->properties[$name] ?? null;

            if ($property instanceof Type && ! self::satisfies($property, $item, $depth + 1)) {
                return false;
            }
        }

        return true;
    }
}
