<?php

namespace Fnematov\ScrambleLaravelData\Support\Relations;

/**
 * An Arazzo 1.0 document of the declared flows of an exported OpenAPI document: every chain of declared `next`
 * relations (`x-relations.next` without `inferred`) from an operation no declared `next` leads to becomes a
 * workflow, one step per operation. A `next` parameter taken from a response or request of the step before is an
 * output of that step and the next step's parameter value; a branch gives one workflow per path.
 */
final class ArazzoDocument
{
    public const VERSION = '1.0.1';

    private const SOURCE = 'api';

    /**
     * @param  array<string, mixed>  $openApi
     * @return array<string, mixed>|null null when the document declares no flow
     */
    public static function fromOpenApi(array $openApi, string $sourceUrl): ?array
    {
        [$edges, $operations] = self::edges($openApi);

        $targets = [];

        foreach ($edges as $next) {
            foreach ($next as $edge) {
                $targets[$edge['operationId']] = true;
            }
        }

        $starts = array_values(array_filter(array_keys($edges), fn (string $operationId) => ! isset($targets[$operationId])));
        $workflows = [];

        foreach ($starts as $start) {
            foreach (self::chains($start, $edges, [$start]) as $chain) {
                $workflows[] = self::workflow($chain, $edges, $operations);
            }
        }

        if ($workflows === []) {
            return null;
        }

        $info = is_array($openApi['info'] ?? null) ? $openApi['info'] : [];

        return [
            'arazzo' => self::VERSION,
            'info' => [
                'title' => (is_string($info['title'] ?? null) ? $info['title'] : 'API').' flows',
                'version' => is_string($info['version'] ?? null) ? $info['version'] : '1.0.0',
            ],
            'sourceDescriptions' => [['name' => self::SOURCE, 'url' => $sourceUrl, 'type' => 'openapi']],
            'workflows' => $workflows,
        ];
    }

    /**
     * @param  array<string, mixed>  $openApi
     * @return array{array<string, list<array{operationId: string, why: ?string, parameters: array<string, mixed>}>>, array<string, array{path: string, parameters: list<array<string, mixed>>}>}
     */
    private static function edges(array $openApi): array
    {
        $edges = [];
        $operations = [];

        foreach (is_array($openApi['paths'] ?? null) ? $openApi['paths'] : [] as $path => $item) {
            foreach (is_array($item) ? $item : [] as $operation) {
                if (! is_array($operation) || ! is_string($id = $operation['operationId'] ?? null)) {
                    continue;
                }

                $operations[$id] = [
                    'path' => (string) $path,
                    'parameters' => array_values(array_filter(is_array($operation['parameters'] ?? null) ? $operation['parameters'] : [], 'is_array')),
                ];

                foreach (is_array($operation['x-relations']['next'] ?? null) ? $operation['x-relations']['next'] : [] as $next) {
                    if (is_array($next) && is_string($next['operationId'] ?? null) && empty($next['inferred'])) {
                        $edges[$id][] = [
                            'operationId' => $next['operationId'],
                            'why' => is_string($next['why'] ?? null) ? $next['why'] : null,
                            'parameters' => is_array($next['parameters'] ?? null) ? $next['parameters'] : [],
                        ];
                    }
                }
            }
        }

        return [$edges, $operations];
    }

    /**
     * @param  array<string, list<array{operationId: string, why: ?string, parameters: array<string, mixed>}>>  $edges
     * @param  list<string>  $chain
     * @return list<list<string>>
     */
    private static function chains(string $operationId, array $edges, array $chain): array
    {
        $chains = [];

        foreach ($edges[$operationId] ?? [] as $edge) {
            if (! in_array($edge['operationId'], $chain, true)) {
                array_push($chains, ...self::chains($edge['operationId'], $edges, [...$chain, $edge['operationId']]));
            }
        }

        return $chains ?: (count($chain) > 1 ? [$chain] : []);
    }

    /**
     * @param  list<string>  $chain
     * @param  array<string, list<array{operationId: string, why: ?string, parameters: array<string, mixed>}>>  $edges
     * @param  array<string, array{path: string, parameters: list<array<string, mixed>>}>  $operations
     * @return array<string, mixed>
     */
    private static function workflow(array $chain, array $edges, array $operations): array
    {
        $steps = [];

        foreach ($chain as $index => $operationId) {
            $steps[$index] = ['stepId' => self::id($operationId), 'operationId' => $operationId];
        }

        foreach ($chain as $index => $operationId) {
            if (! isset($chain[$index + 1])) {
                break;
            }

            $edge = self::edge($edges[$operationId] ?? [], $chain[$index + 1]);
            $next = &$steps[$index + 1];

            if ($edge['why'] !== null) {
                $next['description'] = $edge['why'];
            }

            foreach ($edge['parameters'] as $name => $value) {
                $name = (string) $name;
                $passed = is_string($value) && str_starts_with($value, '$');

                if ($passed) {
                    $steps[$index]['outputs'][$name] = $value;
                }

                $next['parameters'][] = [
                    'name' => $name,
                    'in' => self::location($operations[$chain[$index + 1]] ?? null, $name),
                    'value' => $passed ? '$steps.'.self::id($operationId).'.outputs.'.$name : $value,
                ];
            }

            unset($next);
        }

        return [
            'workflowId' => self::id($chain[0]),
            'summary' => implode(' → ', $chain),
            'steps' => array_values($steps),
        ];
    }

    /**
     * @param  list<array{operationId: string, why: ?string, parameters: array<string, mixed>}>  $edges
     * @return array{operationId: string, why: ?string, parameters: array<string, mixed>}
     */
    private static function edge(array $edges, string $to): array
    {
        foreach ($edges as $edge) {
            if ($edge['operationId'] === $to) {
                return $edge;
            }
        }

        return ['operationId' => $to, 'why' => null, 'parameters' => []];
    }

    /**
     * @param  array{path: string, parameters: list<array<string, mixed>>}|null  $operation
     */
    private static function location(?array $operation, string $name): string
    {
        foreach ($operation['parameters'] ?? [] as $parameter) {
            if (($parameter['name'] ?? null) === $name && is_string($parameter['in'] ?? null)) {
                return $parameter['in'];
            }
        }

        return $operation !== null && str_contains($operation['path'], '{'.$name.'}') ? 'path' : 'query';
    }

    private static function id(string $operationId): string
    {
        return (string) preg_replace('/[^A-Za-z0-9_\-]+/', '_', $operationId);
    }
}
