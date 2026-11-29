<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions;

use Fnematov\ScrambleLaravelData\Extensions\OperationExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Header;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\BooleanType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\NumberType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;

/**
 * Adds `scramble.global_parameters` to every operation and `scramble.global_response_headers` to every
 * response, a referenced response component included. What an operation already documents is kept.
 */
class GlobalParametersExtension extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $this->addParameters($operation);
        $this->addResponseHeaders($operation);
    }

    private function addParameters(Operation $operation): void
    {
        $existing = collect($operation->parameters)
            ->map(fn ($parameter) => $parameter instanceof Parameter ? "{$parameter->name}.{$parameter->in}" : null)
            ->filter()
            ->all();

        foreach ($this->setting('global_parameters') as $definition) {
            if (! is_array($definition) || ! is_string($definition['name'] ?? null) || ! is_string($definition['in'] ?? null)) {
                continue;
            }

            if (in_array("{$definition['name']}.{$definition['in']}", $existing, true)) {
                continue;
            }

            $parameter = Parameter::make($definition['name'], $definition['in'])
                ->setSchema(Schema::fromType(self::type(is_array($definition['schema'] ?? null) ? $definition['schema'] : [])));

            if (is_string($definition['description'] ?? null)) {
                $parameter->description($definition['description']);
            }

            if (($definition['required'] ?? false) === true) {
                $parameter->required(true);
            }

            $operation->addParameters([$parameter]);
        }
    }

    private function addResponseHeaders(Operation $operation): void
    {
        $headers = $this->setting('global_response_headers');

        if ($headers === []) {
            return;
        }

        foreach ($operation->responses ?? [] as $response) {
            $target = $response instanceof Reference && $response->referenceType === 'responses' ? $response->resolve() : $response;

            if (! $target instanceof Response) {
                continue;
            }

            foreach ($headers as $name => $definition) {
                if (! is_string($name) || ! is_array($definition) || isset($target->headers[$name])) {
                    continue;
                }

                $target->addHeader($name, new Header(
                    description: is_string($definition['description'] ?? null) ? $definition['description'] : null,
                    required: is_bool($definition['required'] ?? null) ? $definition['required'] : null,
                    schema: Schema::fromType(self::type(is_array($definition['schema'] ?? null) ? $definition['schema'] : [])),
                ));
            }
        }
    }

    /**
     * A schema written as an array: `type`, `format`, `enum`, `default`, `nullable`, `items`.
     *
     * @param  array<mixed>  $schema
     */
    public static function type(array $schema): Type
    {
        $type = match ($schema['type'] ?? 'string') {
            'integer' => new IntegerType,
            'number' => new NumberType,
            'boolean' => new BooleanType,
            'object' => new ObjectType,
            'array' => (new ArrayType)->setItems(self::type(is_array($schema['items'] ?? null) ? $schema['items'] : [])),
            default => new StringType,
        };

        if (is_string($schema['format'] ?? null)) {
            $type->format($schema['format']);
        }

        if (is_array($schema['enum'] ?? null)) {
            $type->enum(array_values($schema['enum']));
        }

        if (array_key_exists('default', $schema)) {
            $type->default($schema['default']);
        }

        if (($schema['nullable'] ?? false) === true) {
            $type->nullable(true);
        }

        return $type;
    }

    /**
     * @return array<mixed>
     */
    private function setting(string $key): array
    {
        $value = $this->config->get($key, config("scramble.{$key}", []));

        return is_array($value) ? $value : [];
    }
}
