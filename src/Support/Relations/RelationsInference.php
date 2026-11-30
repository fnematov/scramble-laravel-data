<?php

namespace Fnematov\ScrambleLaravelData\Support\Relations;

use Fnematov\ScrambleLaravelData\Attributes\InputFrom;
use Fnematov\ScrambleLaravelData\Attributes\Next;
use Fnematov\ScrambleLaravelData\Attributes\UserInput;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\MediaType;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\RequestBodyObject;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;
use Illuminate\Support\Str;
use Throwable;

/**
 * Relations read off the document itself, each marked `inferred` and never replacing a declared one:
 *
 * - a request field's source — an `exists` rule's table, a route parameter, or an `*_id` / `*_ids` name —
 *   is the list operation of that resource (`GET …/companies`), at `data[].<key>` or `[].<key>`;
 * - the CRUD flow: creating, updating or listing a resource leads to its show operation (`GET …/companies/{company}`),
 *   linked through the created id, the path parameter or the first listed id.
 */
final class RelationsInference
{
    /** @var array<string, array{string, Operation}> resource segment => list operation */
    private array $lists = [];

    /** @var array<string, array{string, Operation, string}> list path => show path, operation, parameter */
    private array $shows = [];

    /**
     * @param  list<array{string, Operation}>  $operations  document path and operation
     */
    public function __construct(private array $operations, private Components $components)
    {
        foreach ($operations as [$path, $operation]) {
            if ($operation->method !== 'get') {
                continue;
            }

            $segment = Str::afterLast($path, '/');

            if (! str_starts_with($segment, '{') && (! isset($this->lists[$segment]) || strlen($path) < strlen($this->lists[$segment][0]))) {
                $this->lists[$segment] = [$path, $operation];
            }

            if (preg_match('#^(.*)/\{([^}]+)\}$#', $path, $match)) {
                $this->shows[$match[1]] ??= [$path, $operation, $match[2]];
            }
        }
    }

    /**
     * @param  list<mixed>  $declared
     * @return list<InputFrom|Next>
     */
    public function infer(string $path, Operation $operation, array $declared): array
    {
        $declaredFields = [];
        $declaredNext = [];

        foreach ($declared as $relation) {
            if ($relation instanceof InputFrom || $relation instanceof UserInput) {
                $declaredFields[$relation->field] = true;
            }

            if ($relation instanceof Next) {
                $declaredNext[$relation->route] = true;
            }
        }

        $inferred = [];

        foreach ($this->fields($path, $operation) as $field => $resource) {
            if (isset($declaredFields[$field]) || $resource === null || ! $list = $this->listFor($resource[0])) {
                continue;
            }

            if ($list[1] === $operation) {
                continue;
            }

            $inferred[] = new InputFrom($field, $this->name($list[1]), $this->itemPath($list[1], $resource[1]), inferred: true);
        }

        if ($next = $this->next($path, $operation)) {
            if (! isset($declaredNext[$next->route])) {
                $inferred[] = $next;
            }
        }

        return $inferred;
    }

    /**
     * The request fields that may point at a resource: field => [resource or table, key], or null.
     *
     * @return array<string, array{string, string}|null>
     */
    private function fields(string $path, Operation $operation): array
    {
        $exists = $operation->getAttribute('existsTables');
        $exists = is_array($exists) ? $exists : [];
        $bindingKeys = $operation->getAttribute('bindingKeys');
        $bindingKeys = is_array($bindingKeys) ? $bindingKeys : [];

        $fields = [];

        preg_match_all('#\{([^}?]+)\??\}#', $path, $matches);

        foreach ($matches[1] as $parameter) {
            $key = $bindingKeys[$parameter] ?? 'id';
            $fields[$parameter] = [$parameter, is_string($key) ? $key : 'id'];
        }

        $names = array_keys($this->bodyProperties($operation));

        foreach ($operation->parameters as $parameter) {
            if ($parameter instanceof Parameter && $parameter->in === 'query') {
                $names[] = $parameter->name;
            }
        }

        foreach ($names as $name) {
            $name = (string) $name;
            $base = preg_match('#\[([^\]]+)\]$#', $name, $match) ? $match[1] : $name;
            $table = $exists[$name] ?? null;

            $fields[$name] = match (true) {
                is_array($table) && is_string($table[0] ?? null) => [$table[0], is_string($table[1] ?? null) ? $table[1] : 'id'],
                (bool) preg_match('/^(.+)_ids?$/', $base, $idMatch) => [$idMatch[1], 'id'],
                default => null,
            };
        }

        return $fields;
    }

    /**
     * @return array{string, Operation}|null
     */
    private function listFor(string $resource): ?array
    {
        $plural = Str::plural($resource);

        foreach (array_unique([$resource, $plural, str_replace('_', '-', $plural), Str::camel($plural)]) as $segment) {
            if (isset($this->lists[$segment])) {
                return $this->lists[$segment];
            }
        }

        return null;
    }

    private function next(string $path, Operation $operation): ?Next
    {
        $method = $operation->method;

        if (in_array($method, ['put', 'patch'], true) && preg_match('#^(.*)/\{([^}]+)\}$#', $path, $match)) {
            $show = $this->shows[$match[1]] ?? null;

            return $show && $show[0] === $path
                ? new Next($this->name($show[1]), parameters: [$show[2] => '$request.path.'.$match[2]], inferred: true)
                : null;
        }

        if (! in_array($method, ['post', 'get'], true) || ! $show = $this->shows[$path] ?? null) {
            return null;
        }

        $key = $show[1]->getAttribute('bindingKeys');
        $key = is_array($key) && is_string($key[$show[2]] ?? null) ? $key[$show[2]] : 'id';
        $body = $this->responseBody($operation);
        $prefix = $body instanceof ObjectType && isset($body->properties['data']) ? '/data' : '';

        $pointer = $method === 'post' ? "{$prefix}/{$key}" : "{$prefix}/0/{$key}";

        return new Next($this->name($show[1]), parameters: [$show[2] => '$response.body#'.$pointer], inferred: true);
    }

    private function itemPath(Operation $list, string $key): string
    {
        $body = $this->responseBody($list);

        return ($body instanceof ObjectType && isset($body->properties['data']) ? 'data[].' : '[].').$key;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function bodyProperties(Operation $operation): array
    {
        $body = $operation->requestBodyObject;

        if (! $body instanceof RequestBodyObject) {
            return [];
        }

        foreach ($body->content as $content) {
            $schema = $content instanceof MediaType ? $content->schema : $content;
            $type = $this->resolve($schema);

            if ($type instanceof ObjectType) {
                return $type->properties;
            }
        }

        return [];
    }

    private function responseBody(Operation $operation): ?Type
    {
        foreach ($operation->responses ?? [] as $response) {
            if ($response instanceof Response && (int) $response->code >= 200 && (int) $response->code < 300 && isset($response->content['application/json'])) {
                return $this->resolve($response->getContent('application/json'));
            }
        }

        return null;
    }

    private function resolve(mixed $schema): ?Type
    {
        try {
            if ($schema instanceof Reference) {
                $schema = $this->components->get($schema);
            }
        } catch (Throwable) {
            return null;
        }

        $type = $schema instanceof Schema ? $schema->type : ($schema instanceof Type ? $schema : null);

        if ($type instanceof Reference) {
            return $this->resolve($type);
        }

        return $type;
    }

    private function name(Operation $operation): string
    {
        $uri = $operation->getAttribute('routeUri');

        return $operation->operationId ?? (is_string($uri) ? $uri : strtoupper($operation->method).' '.$operation->path);
    }
}
