<?php

namespace Fnematov\ScrambleLaravelData\Support\Relations;

use Fnematov\ScrambleLaravelData\Attributes\Before;
use Fnematov\ScrambleLaravelData\Attributes\InputFrom;
use Fnematov\ScrambleLaravelData\Attributes\Next;
use Fnematov\ScrambleLaravelData\Attributes\UserInput;
use Fnematov\ScrambleLaravelData\Contracts\DocumentTransformer;
use Fnematov\ScrambleLaravelData\Diagnostics\DiagnosticSeverity;
use Fnematov\ScrambleLaravelData\Diagnostics\GenericDiagnostic;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\Generator\Link;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RelationsExtension;
use LogicException;

/**
 * Turns the relations collected per operation into the document: `x-relations` on each operation
 * (`input_from`, `used_by` — the reverse of every `input_from` — `next`, `before`), an OpenAPI link on the
 * first 2xx response for each `next`, and a Markdown section in the description for viewers that render
 * neither. A relation naming a route that is not documented is reported, or fails the export in strict mode.
 */
class RelationsDocumentTransformer implements DocumentTransformer
{
    /** @var array<string, Operation> */
    private array $index = [];

    /** @var array<string, true> */
    private array $reported = [];

    public function handle(OpenApi $document, OpenApiContext $context): void
    {
        $pairs = $this->operations($document);
        $operations = array_column($pairs, 1);
        $this->index = $this->index($operations);
        $inference = config('scramble.relations.infer', true) ? new RelationsInference($pairs, $document->components) : null;
        $paths = new RelationPaths($document->components);
        $anchor = OperationAnchor::for($context->config->get('renderer'));
        $documentPaths = [];

        foreach ($pairs as [$path, $operation]) {
            $documentPaths[spl_object_id($operation)] = $path;
        }

        $href = function (string $operationId) use ($anchor, $documentPaths) {
            $operation = $this->index[$operationId] ?? null;

            return $anchor->markdownHref($operationId, $operation, $operation ? $documentPaths[spl_object_id($operation)] ?? null : null);
        };

        /** @var array<string, array<string, list<array<string, mixed>>>> $sections */
        $sections = [];

        foreach ($pairs as [$path, $operation]) {
            $relations = $operation->getAttribute(RelationsExtension::ATTRIBUTE);
            $relations = is_array($relations) ? array_values($relations) : [];

            if ($inference) {
                $relations = [...$relations, ...$inference->infer($path, $operation, $relations)];
            }

            if (! $relations) {
                continue;
            }

            $self = $this->label($operation);

            foreach ($relations as $relation) {
                $this->verify($relation, $operation, $self, $paths, $context);

                $section = match (true) {
                    $relation instanceof UserInput => ['input_from', array_filter(['field' => $relation->field, 'user_input' => true, 'note' => $relation->note], fn ($v) => $v !== null)],
                    $relation instanceof InputFrom => ['input_from', array_filter([
                        'field' => $relation->field,
                        'operationId' => $this->resolve($relation->route, $self, $context),
                        'path' => $relation->path,
                        'note' => $relation->note,
                        'inferred' => $relation->inferred ?: null,
                    ], fn ($v) => $v !== null)],
                    $relation instanceof Next => ['next', array_filter([
                        'operationId' => $this->resolve($relation->route, $self, $context),
                        'why' => $relation->why,
                        'parameters' => $relation->parameters ?: null,
                        'inferred' => $relation->inferred ?: null,
                    ], fn ($v) => $v !== null)],
                    $relation instanceof Before => ['before', array_filter([
                        'operationId' => $this->resolve($relation->route, $self, $context),
                        'why' => $relation->why,
                    ], fn ($v) => $v !== null)],
                    default => null,
                };

                if ($section !== null && ! in_array($section[1], $sections[$self][$section[0]] ?? [], true)) {
                    $sections[$self][$section[0]][] = $section[1];
                }
            }
        }

        foreach ($sections as $self => $operationSections) {
            foreach ($operationSections['input_from'] ?? [] as $input) {
                $source = $input['operationId'] ?? null;

                if (is_string($source) && isset($this->index[$source])) {
                    $entry = ['operationId' => $self, 'field' => $input['field'] ?? null];

                    if (! in_array($entry, $sections[$source]['used_by'] ?? [], true)) {
                        $sections[$source]['used_by'][] = $entry;
                    }
                }
            }
        }

        foreach ($sections as $self => $operationSections) {
            $operation = $this->index[$self] ?? null;

            if (! $operation) {
                continue;
            }

            $ordered = array_filter([
                'input_from' => $operationSections['input_from'] ?? [],
                'used_by' => $operationSections['used_by'] ?? [],
                'next' => $operationSections['next'] ?? [],
                'before' => $operationSections['before'] ?? [],
            ]);

            $operation->setExtensionProperty('relations', $ordered);
            $this->addLinks($operation, $ordered['next'] ?? []);
            $this->markSources($operation, $ordered['input_from'] ?? [], $paths);

            if (config('scramble.relations.markdown', true)) {
                $operation->description(trim($operation->description."\n\n".RelationsMarkdown::render($ordered, $href)));
            }
        }
    }

    /**
     * `x-source` on the parameter or request body field each `input_from` names: the operations (and response
     * paths) its value comes from. A field in a shared component lists the sources of every operation using it.
     *
     * @param  list<array<string, mixed>>  $inputs
     */
    private function markSources(Operation $operation, array $inputs, RelationPaths $paths): void
    {
        foreach ($inputs as $input) {
            if (! is_string($input['field'] ?? null) || ! is_string($input['operationId'] ?? null)) {
                continue;
            }

            $source = array_filter(['operationId' => $input['operationId'], 'path' => $input['path'] ?? null], fn ($value) => $value !== null);

            foreach ($paths->requestTargets($operation, $input['field']) as $target) {
                $sources = $target->hasExtensionProperty('source') ? $target->getExtensionProperty('source') : [];
                $sources = is_array($sources) ? $sources : [];

                if (! in_array($source, $sources, true)) {
                    $target->setExtensionProperty('source', [...$sources, $source]);
                }
            }
        }
    }

    /**
     * @return list<array{string, Operation}> the document path and the operation
     */
    private function operations(OpenApi $document): array
    {
        $operations = [];

        foreach ($document->paths as $path) {
            foreach ($path->operations as $operation) {
                $operations[] = ['/'.ltrim($path->path, '/'), $operation];
            }
        }

        return $operations;
    }

    /**
     * Every name an operation can be referred to by: its operationId, its route name and `METHOD /uri`.
     *
     * @param  list<Operation>  $operations
     * @return array<string, Operation>
     */
    private function index(array $operations): array
    {
        $index = [];

        foreach ($operations as $operation) {
            foreach ([$operation->operationId, $operation->getAttribute('routeName'), $operation->getAttribute('routeUri')] as $name) {
                if (is_string($name) && $name !== '' && ! isset($index[$name])) {
                    $index[$name] = $operation;
                }
            }
        }

        return $index;
    }

    private function label(Operation $operation): string
    {
        return $operation->operationId ?? strtoupper($operation->method).' '.$operation->path;
    }

    private function resolve(string $route, string $self, OpenApiContext $context): string
    {
        if (isset($this->index[$route])) {
            return $this->label($this->index[$route]);
        }

        $this->report("{$self}: the relation names '{$route}', which is not a documented route", $context);

        return $route;
    }

    /**
     * A declared source names a field the request has and, when its route is documented, a path its response has.
     */
    private function verify(mixed $relation, Operation $operation, string $self, RelationPaths $paths, OpenApiContext $context): void
    {
        if (! $relation instanceof InputFrom && ! $relation instanceof UserInput) {
            return;
        }

        if ($relation instanceof InputFrom && $relation->inferred) {
            return;
        }

        if (! $paths->requestHas($operation, $relation->field)) {
            $this->report("{$self}: the relation names the field '{$relation->field}', which the request does not have", $context);
        }

        if (! $relation instanceof InputFrom || ! $source = $this->index[$relation->route] ?? null) {
            return;
        }

        if ($paths->responseHas($source, $relation->path) === false) {
            $this->report("{$self}: the source path '{$relation->path}' of '{$relation->field}' is not in the response of {$this->label($source)}", $context);
        }
    }

    private function report(string $message, OpenApiContext $context): void
    {
        if (config('scramble.relations.strict', false)) {
            throw new LogicException($message.'.');
        }

        // reportOnce() keys a generic diagnostic by its code and context, not its message: one per message here.
        if (! isset($this->reported[$message])) {
            $this->reported[$message] = true;
            $context->diagnostics->report(new GenericDiagnostic(DiagnosticSeverity::Warning, $message.'; it is kept as written.'));
        }
    }

    /**
     * @param  list<array<string, mixed>>  $next
     */
    private function addLinks(Operation $operation, array $next): void
    {
        $response = collect($operation->responses ?? [])
            ->first(fn ($response) => $response instanceof Response && (int) $response->code >= 200 && (int) $response->code < 300);

        if (! $response instanceof Response) {
            return;
        }

        foreach ($next as $item) {
            $target = $item['operationId'] ?? null;

            if (! is_string($target) || ! isset($this->index[$target])) {
                continue;
            }

            $parameters = $item['parameters'] ?? [];
            $why = $item['why'] ?? null;

            $response->addLink($target, new Link(
                operationId: $target,
                parameters: is_array($parameters) ? $parameters : [],
                description: is_string($why) ? $why : null,
            ));
        }
    }
}
