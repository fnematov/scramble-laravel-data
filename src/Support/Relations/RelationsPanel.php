<?php

namespace Fnematov\ScrambleLaravelData\Support\Relations;

/**
 * The relations panel's data: per operation, keyed by the id Fabric routes it under (`#operations/<id>` —
 * the operationId, else `<method>-<path with "/" as "-" and no braces>`), its `x-relations` and the links of
 * its responses. The viewer shows only the entry of the operation currently open.
 */
class RelationsPanel
{
    private const METHODS = ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace', 'query'];

    public static function present(mixed $spec): bool
    {
        return self::operations($spec) !== [];
    }

    /**
     * @return array<string, array{label: string, relations: array<string, mixed>, links: list<array<string, mixed>>}>
     */
    public static function operations(mixed $spec): array
    {
        $spec = is_array($spec) ? $spec : [];
        $paths = is_array($spec['paths'] ?? null) ? $spec['paths'] : [];
        $operations = [];

        foreach ($paths as $path => $pathItem) {
            foreach (is_array($pathItem) ? $pathItem : [] as $method => $operation) {
                if (! is_array($operation) || ! in_array($method, self::METHODS, true)) {
                    continue;
                }

                $relations = is_array($operation['x-relations'] ?? null) ? $operation['x-relations'] : [];
                $links = self::links($operation, $spec);

                if ($relations === [] && $links === []) {
                    continue;
                }

                $operations[self::routeId((string) $method, (string) $path, $operation)] = [
                    'label' => strtoupper((string) $method).' '.$path,
                    'relations' => $relations,
                    'links' => $links,
                ];
            }
        }

        return $operations;
    }

    /**
     * @param  array<mixed>  $operation
     */
    private static function routeId(string $method, string $path, array $operation): string
    {
        $operationId = $operation['operationId'] ?? null;

        if (is_string($operationId)) {
            return $operationId;
        }

        return strtolower($method).'-'.str_replace(['/', '{', '}'], ['-', '', ''], $path);
    }

    /**
     * @param  array<mixed>  $operation
     * @param  array<mixed>  $spec
     * @return list<array<string, mixed>>
     */
    private static function links(array $operation, array $spec): array
    {
        $links = [];

        foreach (is_array($operation['responses'] ?? null) ? $operation['responses'] : [] as $status => $response) {
            $response = self::resolve($response, $spec);

            foreach (is_array($response['links'] ?? null) ? $response['links'] : [] as $name => $link) {
                $link = self::resolve($link, $spec);

                $links[] = array_filter([
                    'name' => (string) $name,
                    'status' => (string) $status,
                    'operationId' => is_string($link['operationId'] ?? null) ? $link['operationId'] : null,
                    'operationRef' => is_string($link['operationRef'] ?? null) ? $link['operationRef'] : null,
                    'description' => is_string($link['description'] ?? null) ? $link['description'] : null,
                ], fn ($value) => $value !== null);
            }
        }

        return $links;
    }

    /**
     * @param  array<mixed>  $spec
     * @return array<mixed>
     */
    private static function resolve(mixed $item, array $spec): array
    {
        $ref = is_array($item) ? ($item['$ref'] ?? null) : null;

        if (is_string($ref) && str_starts_with($ref, '#/components/')) {
            $item = $spec;

            foreach (explode('/', substr($ref, 2)) as $segment) {
                $item = is_array($item) ? ($item[str_replace(['~1', '~0'], ['/', '~'], $segment)] ?? null) : null;
            }
        }

        return is_array($item) ? $item : [];
    }
}
