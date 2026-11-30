<?php

namespace Fnematov\ScrambleLaravelData\Support\LaravelData;

use BackedEnum;
use ReflectionMethod;
use Spatie\LaravelData\Contracts\PropertyMorphableData;
use Spatie\LaravelData\Support\DataConfig;
use Spatie\LaravelData\Support\DataProperty;
use Throwable;

/**
 * The discriminator of an abstract property-morphable Data: its one #[PropertyForMorph] property and the
 * concrete class `morph()` answers for each value. The values are the enum cases when the property is a
 * backed enum, otherwise the string literals in `morph()`'s source; each is kept only when `morph()` itself
 * maps it to a subclass, so the map is what laravel-data resolves at runtime.
 */
final class MorphMap
{
    /**
     * @param  array<string, class-string>  $classes  discriminator value => concrete Data class
     */
    private function __construct(
        public readonly DataProperty $property,
        public readonly array $classes,
    ) {}

    public static function of(string $className): ?self
    {
        if (! is_a($className, PropertyMorphableData::class, true)) {
            return null;
        }

        $dataClass = app(DataConfig::class)->getDataClass($className);

        if (! $dataClass->isAbstract) {
            return null;
        }

        $morphable = $dataClass->properties->filter(fn (DataProperty $property) => $property->morphable)->values();

        if ($morphable->count() !== 1) {
            return null;
        }

        /** @var DataProperty $property */
        $property = $morphable->first();
        $classes = [];

        foreach (self::candidates($className, $property) as $value => $payloadValue) {
            try {
                $resolved = $className::morph([$property->name => $payloadValue]);
            } catch (Throwable) {
                continue;
            }

            if (is_string($resolved) && is_subclass_of($resolved, $className) && ! isset($classes[$value])) {
                $classes[(string) $value] = $resolved;
            }
        }

        return $classes ? new self($property, $classes) : null;
    }

    /**
     * @return array<string|int, mixed> the documented value => the value morph() receives
     */
    private static function candidates(string $className, DataProperty $property): array
    {
        $enum = $property->type->findAcceptedTypeForBaseType(BackedEnum::class);

        if ($enum !== null && is_subclass_of($enum, BackedEnum::class)) {
            $candidates = [];

            foreach ($enum::cases() as $case) {
                $candidates[$case->value] = $case;
            }

            return $candidates;
        }

        $method = new ReflectionMethod($className, 'morph');
        $file = $method->getFileName();

        if ($file === false || ($lines = @file($file)) === false) {
            return [];
        }

        $source = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
        $candidates = [];

        foreach (token_get_all('<?php '.$source) as $token) {
            if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
                $value = stripcslashes(substr($token[1], 1, -1));
                $candidates[$value] = $value;
            }
        }

        return $candidates;
    }
}
