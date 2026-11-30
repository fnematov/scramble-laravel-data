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
use Fnematov\ScrambleLaravelData\Support\Generator\Types\NullType;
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

    public const DATA_CLASS = 'scramble.dataClass';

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
        $classes = self::componentClasses($context);
        $names = self::componentNames(array_keys($document->components->schemas));

        foreach ($document->components->schemas as $fullName => $schema) {
            if ($schema instanceof Schema) {
                $class = self::componentClass((string) $fullName, $schema->type, $classes);
                $this->walk($schema->type, '', '', 'component', $class, $names[$fullName] ?? (string) $fullName);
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

        $this->rebuildComponentExamples($document);
    }

    /**
     * A component example embeds its nested components' stored examples, so all are cleared first: every rebuild
     * then reads its children fresh from their properties, whatever the document order, and `SchemaExample` stops
     * a cycle.
     */
    private function rebuildComponentExamples(OpenApi $document): void
    {
        $components = [];

        foreach ($document->components->schemas as $schema) {
            if ($schema instanceof Schema && $schema->type instanceof ObjectType && $schema->type->getAttribute(self::AUTO_EXAMPLE)) {
                $schema->type->examples([]);
                $components[] = $schema->type;
            }
        }

        foreach ($components as $type) {
            $example = SchemaExample::forComponent($type);

            if ($example !== null) {
                $type->examples([$example]);
            }
        }
    }

    /**
     * Component key → class, from the references the type transformer registered (it keys them by class and
     * names the component by the class's short name or `#[SchemaName]`).
     *
     * @return array<string, class-string>
     */
    private static function componentClasses(OpenApiContext $context): array
    {
        $classes = [];

        foreach ($context->references->schemas->items as $referenceId => $references) {
            foreach ($references as $reference) {
                if (is_string($reference->fullName) && class_exists($referenceId)) {
                    $classes[$reference->fullName] = $referenceId;
                }
            }
        }

        return $classes;
    }

    /**
     * @param  array<string, class-string>  $classes
     */
    private static function componentClass(string $key, Type $type, array $classes): ?string
    {
        $class = $type->getAttribute(self::DATA_CLASS) ?? $classes[$key] ?? null;

        if (is_string($class) && class_exists($class)) {
            return $class;
        }

        if (class_exists($key)) {
            return $key;
        }

        return str_ends_with($key, 'Request') && class_exists($base = substr($key, 0, -strlen('Request'))) ? $base : null;
    }

    /**
     * The name each component key is published under: its short name, or the full key when an earlier key already
     * took that short name. Computed apart from `Components::uniqueSchemaName()`, which remembers what it hands out.
     *
     * @param  array<int|string>  $keys
     * @return array<string, string>
     */
    private static function componentNames(array $keys): array
    {
        $taken = [];
        $names = [];

        foreach ($keys as $key) {
            $key = (string) $key;
            $short = class_basename($key);

            if (! isset($taken[$short]) || $taken[$short] === $key) {
                $taken[$short] = $key;
                $names[$key] = str_replace('\\', '.', $short);
            } else {
                $names[$key] = str_replace('\\', '.', $key);
            }
        }

        return $names;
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

            $this->walk($parameter->schema->type, $name, $parameter->name, $parameter->in, null, null);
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
                $this->walk($schema->type, '', '', $location, null, null);
            }
        }
    }

    /**
     * A member of a combined type gets no example of its own: one on a member stops `anyOf` collapsing to a type
     * list, so the combined node carries it instead.
     */
    private function walk(Type $type, string $name, string $path, string $location, ?string $class, ?string $component, bool $member = false): void
    {
        if ($type instanceof Reference || isset($this->visited[spl_object_id($type)])) {
            return;
        }

        $this->visited[spl_object_id($type)] = true;

        if (! $member && ! self::hasExample($type)) {
            $this->provide($type, $name, $path, $location, $class, $component);
        }

        if ($type instanceof ObjectType) {
            foreach ($type->properties as $propertyName => $property) {
                if ($property !== null) {
                    $this->walk($property, (string) $propertyName, ltrim($path.'.'.$propertyName, '.'), $location, $class, $component);
                }
            }

            if ($type->additionalProperties instanceof Type) {
                $this->walk($type->additionalProperties, $name, ltrim($path.'.*', '.'), $location, $class, $component);
            }
        }

        if ($type instanceof ArrayType) {
            $this->walk($type->items, $name, ltrim($path.'.*', '.'), $location, $class, $component);
        }

        if ($type instanceof AnyOf || $type instanceof OneOf || $type instanceof AllOf) {
            foreach ($type->items as $item) {
                $this->walk($item, $name, $path, $location, $class, $component, member: true);
            }
        }
    }

    private function provide(Type $type, string $name, string $path, string $location, ?string $class, ?string $component): void
    {
        $members = $type instanceof AnyOf || $type instanceof OneOf || $type instanceof AllOf
            ? array_filter($type->items, fn (Type $item) => ! $item instanceof NullType && ! $item instanceof Reference)
            : [$type];

        foreach ($members as $member) {
            $context = new ExampleContext(
                name: $name,
                path: $path,
                location: $location,
                schema: $member,
                class: $class,
                rules: self::rules($member) ?: self::rules($type),
                component: $component,
            );

            foreach ($this->providers as $provider) {
                $example = $provider->example($context);

                if ((is_scalar($example) || is_array($example)) && ExampleValidator::satisfies($type, $example)) {
                    $type->examples([$example]);

                    return;
                }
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
