<?php

namespace Fnematov\ScrambleLaravelData\DocumentTransformers;

use Fnematov\ScrambleLaravelData\Contracts\DocumentTransformer;
use Fnematov\ScrambleLaravelData\Contracts\ExampleProvider;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\Examples\ExampleContext;
use Fnematov\ScrambleLaravelData\Support\Examples\ExampleValidator;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\AllOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\AnyOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\OneOf;
use Fnematov\ScrambleLaravelData\Support\Generator\MediaType;
use Fnematov\ScrambleLaravelData\Support\Generator\MissingValue;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\RequestBodyObject;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;
use Fnematov\ScrambleLaravelData\Support\LaravelData\SchemaExample;

/**
 * Asks the `scramble.examples.providers` for an example of every schema node that has none — component properties,
 * parameters, request bodies and responses — and keeps the first that satisfies the node. Runs on the finished
 * document, so component names are already fixed; a `$ref` is never given a sibling example. A response Data
 * component's own example is then rebuilt from its properties' new examples.
 */
final class ApplyExampleProviders implements DocumentTransformer
{
    public const AUTO_EXAMPLE = 'scramble.autoExample';

    /** @var list<ExampleProvider> */
    private array $providers = [];

    /** @var array<int, true> */
    private array $visited = [];

    public function handle(OpenApi $document, OpenApiContext $context): void
    {
        $this->providers = self::providers();

        if ($this->providers === []) {
            return;
        }

        $this->visited = [];

        foreach ($document->components->schemas as $fullName => $schema) {
            if ($schema instanceof Schema) {
                $class = class_exists($fullName) ? $fullName : null;
                $this->walk($schema->type, '', '', 'component', $class);
            }
        }

        foreach ($document->components->parameters as $parameter) {
            if ($parameter instanceof Parameter) {
                $this->walkParameter($parameter);
            }
        }

        foreach ($document->components->requestBodies as $requestBody) {
            if ($requestBody instanceof RequestBodyObject) {
                $this->walkContent($requestBody->content, 'body');
            }
        }

        foreach ($document->components->responses as $response) {
            if ($response instanceof Response) {
                $this->walkContent($response->content, 'response');
            }
        }

        foreach ($document->paths as $path) {
            foreach ($path->parameters as $parameter) {
                if ($parameter instanceof Parameter) {
                    $this->walkParameter($parameter);
                }
            }

            foreach ([...$path->operations, ...$path->additionalOperations] as $operation) {
                foreach ($operation->parameters as $parameter) {
                    if ($parameter instanceof Parameter) {
                        $this->walkParameter($parameter);
                    }
                }

                if ($operation->requestBodyObject instanceof RequestBodyObject) {
                    $this->walkContent($operation->requestBodyObject->content, 'body');
                }

                foreach ($operation->responses ?? [] as $response) {
                    if ($response instanceof Response) {
                        $this->walkContent($response->content, 'response');
                    }
                }
            }
        }

        foreach ($document->components->schemas as $schema) {
            if ($schema instanceof Schema && $schema->type instanceof ObjectType && $schema->type->getAttribute(self::AUTO_EXAMPLE)) {
                $example = SchemaExample::forComponent($schema->type);

                if ($example !== null) {
                    $schema->type->examples([$example]);
                }
            }
        }
    }

    /**
     * @return list<ExampleProvider>
     */
    private static function providers(): array
    {
        $providers = [];

        foreach ((array) config('scramble.examples.providers', []) as $provider) {
            $instance = is_string($provider) ? app($provider) : $provider;

            if ($instance instanceof ExampleProvider) {
                $providers[] = $instance;
            }
        }

        return $providers;
    }

    private function walkParameter(Parameter $parameter): void
    {
        if ($parameter->schema instanceof Schema) {
            $name = preg_match('/\[([^\[\]]*)\]$/', $parameter->name, $matches) && $matches[1] !== ''
                ? $matches[1]
                : $parameter->name;

            $this->walk($parameter->schema->type, $name, $parameter->name, $parameter->in, null);
        }
    }

    /**
     * @param  array<string, MediaType|Schema|Reference>  $content
     */
    private function walkContent(array $content, string $location): void
    {
        foreach ($content as $media) {
            $schema = $media instanceof MediaType ? $media->schema : $media;

            if ($schema instanceof Schema) {
                $this->walk($schema->type, '', '', $location, null);
            }
        }
    }

    private function walk(Type $type, string $name, string $path, string $location, ?string $class): void
    {
        if ($type instanceof Reference || isset($this->visited[spl_object_id($type)])) {
            return;
        }

        $this->visited[spl_object_id($type)] = true;

        if (! self::hasExample($type)) {
            $this->provide($type, $name, $path, $location, $class);
        }

        if ($type instanceof ObjectType) {
            foreach ($type->properties as $propertyName => $property) {
                if ($property !== null) {
                    $this->walk($property, (string) $propertyName, ltrim($path.'.'.$propertyName, '.'), $location, $class);
                }
            }

            if ($type->additionalProperties instanceof Type) {
                $this->walk($type->additionalProperties, $name, ltrim($path.'.*', '.'), $location, $class);
            }
        }

        if ($type instanceof ArrayType) {
            $this->walk($type->items, $name, ltrim($path.'.*', '.'), $location, $class);
        }

        if ($type instanceof AnyOf || $type instanceof OneOf || $type instanceof AllOf) {
            foreach ($type->items as $item) {
                $this->walk($item, $name, $path, $location, $class);
            }
        }
    }

    private function provide(Type $type, string $name, string $path, string $location, ?string $class): void
    {
        if ($type instanceof AnyOf || $type instanceof OneOf || $type instanceof AllOf) {
            return;
        }

        $context = new ExampleContext(
            name: $name,
            path: $path,
            location: $location,
            schema: $type,
            class: $class,
            rules: self::rules($type),
        );

        foreach ($this->providers as $provider) {
            $example = $provider->example($context);

            if ((is_scalar($example) || is_array($example)) && ExampleValidator::satisfies($type, $example)) {
                $type->examples([$example]);

                return;
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function rules(Type $type): array
    {
        $rules = $type->getAttribute('validationRules', []);

        return is_array($rules) ? array_values(array_filter($rules, 'is_string')) : [];
    }

    private static function hasExample(Type $type): bool
    {
        foreach ($type->examples as $example) {
            if (! $example instanceof MissingValue) {
                return true;
            }
        }

        return ! $type->example instanceof MissingValue; // @phpstan-ignore property.deprecated
    }
}
