<?php

namespace Fnematov\ScrambleLaravelData\Support\Examples;

use Fnematov\ScrambleLaravelData\Support\Generator\MissingValue;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\NumberType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;

/**
 * What an example provider knows about the node it is asked for.
 *
 * `path` is the dotted way from the root of the schema to the node, the same shape as validation rule keys
 * (`items.*.sku`); a parameter's path is its name (`filter[status]`). `location` is `component`, `body`, `response`
 * or the parameter's `in` (`query`, `path`, `header`, `cookie`). `class` is the class a component was built from
 * (a Data request component included) and `component` its name in the document; both are null outside a component.
 */
final class ExampleContext
{
    /**
     * @param  list<string>  $rules  the field's validation rules, when the node was built from them
     */
    public function __construct(
        public readonly string $name,
        public readonly string $path,
        public readonly string $location,
        public readonly Type $schema,
        public readonly ?string $class = null,
        public readonly array $rules = [],
        public readonly ?string $component = null,
    ) {}

    /** The OpenAPI type: `string`, `integer`, `number`, `boolean`, `array`, `object`, … */
    public function type(): string
    {
        return $this->schema->type;
    }

    public function format(): ?string
    {
        return $this->schema->format !== '' ? $this->schema->format : null;
    }

    /** @return array<int, mixed> */
    public function enum(): array
    {
        return array_values(array_filter($this->schema->enum, fn ($case) => $case !== null));
    }

    public function pattern(): ?string
    {
        return $this->schema->pattern;
    }

    public function nullable(): bool
    {
        return $this->schema->nullable;
    }

    public function hasDefault(): bool
    {
        return ! $this->schema->default instanceof MissingValue;
    }

    public function minimum(): int|float|null
    {
        return $this->schema instanceof NumberType ? self::number($this->schema->min) : null;
    }

    public function maximum(): int|float|null
    {
        return $this->schema instanceof NumberType ? self::number($this->schema->max) : null;
    }

    public function minLength(): ?int
    {
        return $this->schema instanceof StringType && is_numeric($this->schema->min) ? (int) $this->schema->min : null;
    }

    public function maxLength(): ?int
    {
        return $this->schema instanceof StringType && is_numeric($this->schema->max) ? (int) $this->schema->max : null;
    }

    public function minItems(): ?int
    {
        return $this->schema instanceof ArrayType && is_numeric($this->schema->minItems) ? (int) $this->schema->minItems : null;
    }

    public function maxItems(): ?int
    {
        return $this->schema instanceof ArrayType && is_numeric($this->schema->maxItems) ? (int) $this->schema->maxItems : null;
    }

    /**
     * The parameters of a validation rule by name (`digits:9` → `['9']`), or null when the rule is absent.
     *
     * @return list<string>|null
     */
    public function rule(string $name): ?array
    {
        foreach ($this->rules as $rule) {
            [$ruleName, $parameters] = array_pad(explode(':', $rule, 2), 2, '');

            if ($ruleName === $name) {
                return $parameters === '' ? [] : explode(',', $parameters);
            }
        }

        return null;
    }

    private static function number(mixed $value): int|float|null
    {
        return is_numeric($value) ? $value + 0 : null;
    }
}
