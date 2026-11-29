<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions;

use Fnematov\ScrambleLaravelData\Contracts\OperationTransformer;
use Fnematov\ScrambleLaravelData\Diagnostics\AbstractDiagnostic;
use Fnematov\ScrambleLaravelData\Diagnostics\DiagnosticsCollector;
use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Fnematov\ScrambleLaravelData\Scramble;
use Fnematov\ScrambleLaravelData\Support\ContainerUtils;
use Fnematov\ScrambleLaravelData\Support\Factories\JsonApiQueryParameterFactory;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\AllOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\RequestBodyObject;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\ParameterExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesExtractor\DeepParametersMerger;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesExtractor\ParametersExtractionResult;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesExtractor\QueryParametersConverter;
use Fnematov\ScrambleLaravelData\Support\ProNudge\ProNudgeCollector;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

class RequestBodyExtension implements OperationTransformer
{
    const HTTP_METHODS_WITHOUT_REQUEST_BODY = ['get', 'delete', 'head'];

    /**
     * Where validated input is documented: query for GET and HEAD; for DELETE, `scramble.delete_body`
     * (`body` by default — Laravel reads a DELETE body, and a field such as a password must stay out of the URL).
     *
     * @return 'query'|'body'
     */
    public static function validatedInputLocation(string $method): string
    {
        return match (mb_strtolower($method)) {
            'get', 'head' => 'query',
            'delete' => config('scramble.delete_body', 'body') === 'query' ? 'query' : 'body',
            default => 'body',
        };
    }

    public function __construct(
        protected TypeTransformer $openApiTransformer,
        protected GeneratorConfig $config,
        protected DiagnosticsCollector $diagnostics,
        private readonly ProNudgeCollector $proNudge,
    ) {}

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $description = Str::of($routeInfo->phpDoc()->getAttribute('description') ?: ''); // @phpstan-ignore argument.type

        /** @var Collection<int, ParametersExtractionResult> $rulesResults */
        $rulesResults = collect();

        try {
            $rulesResults = collect($this->extractParameters($operation, $routeInfo));
        } catch (Throwable $exception) {
            $this->diagnostics->report(AbstractDiagnostic::fromThrowable($exception));

            if (Scramble::shouldThrowOnError()) {
                throw $exception;
            }

            $description = $description->append('⚠️ Cannot generate request documentation: '.$exception->getMessage());
        }

        // Only set summary and description from PHPDoc if they haven't been set by other extensions (e.g., Endpoint attribute)
        if (empty($operation->summary)) {
            $operation->summary(Str::of($routeInfo->phpDoc()->getAttribute('summary') ?: '')->rtrim('.'));  // @phpstan-ignore argument.type
        }

        if (empty($operation->description)) {
            $operation->description($description);
        }

        $allParams = $rulesResults
            ->flatMap(fn ($p) => $p->parameters)
            ->unique(fn ($p) => "$p->name.$p->in")
            ->values()
            ->all();

        if (empty($allParams)) {
            return;
        }

        // A DELETE keeps a body when an extractor put parameters there explicitly, as laravel-data does.
        $deleteWithBody = $operation->method === 'delete'
            && collect($allParams)->contains(fn (Parameter $p) => $p->in === 'body');

        if (in_array($operation->method, static::HTTP_METHODS_WITHOUT_REQUEST_BODY) && ! $deleteWithBody) {
            $operation->addParameters($this->prepareQueryParams($allParams));

            return;
        }

        [$nonBodyParams, $bodyParams] = array_map(
            fn ($c) => $c->all(),
            collect($allParams)
                ->partition(fn (Parameter $p) => $p->in !== 'body' || $p->getAttribute('isInQuery') || $p->getAttribute('nonBody'))
                ->all(),
        );

        $operation->addParameters($this->prepareQueryParams($nonBodyParams));

        if (! $bodyParams) {
            return;
        }

        [$schemaResults, $schemalessResults] = $rulesResults->partition('schemaName')->all();
        $schemalessResults = collect([$this->mergeSchemalessRulesResults($schemalessResults->values())]);

        $schemas = $schemaResults->merge($schemalessResults)
            ->map(function (ParametersExtractionResult $r) use ($nonBodyParams) {
                $qpNames = collect($nonBodyParams)->keyBy(fn ($p) => "$p->name.$p->in");

                $r->parameters = collect($r->parameters)->filter(fn ($p) => ! $qpNames->has("$p->name.$p->in"))->values()->all();

                return $r;
            })
            ->filter(fn (ParametersExtractionResult $r) => count($r->parameters) || $r->schemaName)
            ->map(fn (ParametersExtractionResult $r) => $this->makeSchemaFromResults($r, $operation->method));

        if ($schemas->isEmpty()) {
            return;
        }

        $schema = $this->makeComposedRequestBodySchema($schemas);
        if (! $schema instanceof Reference) {
            $schema = Schema::fromType($schema);
        }

        $operation->addRequestBodyObject(
            RequestBodyObject::make()
                ->setContent($this->getMediaType($operation, $routeInfo, $allParams), $schema)
                ->required($this->isSchemaRequired($schema))
        );
    }

    protected function isSchemaRequired(Reference|Schema $schema): bool
    {
        $schema = $schema instanceof Reference
            ? $schema->resolve()
            : $schema;

        $type = $schema instanceof Schema ? $schema->type : $schema;

        if ($type instanceof ObjectType) {
            return count($type->required) > 0;
        }

        return false;
    }

    protected function makeSchemaFromResults(ParametersExtractionResult $result, string $method): Type
    {
        $requestBodySchema = Schema::createFromParameters(
            $parameters = $this->unescapeEscapedDotNamedParameters($this->convertDotNamedParamsToComplexStructures($result->parameters))
        );

        if (count($parameters) === 1 && $parameters[0]->name === '*' && $parameters[0]->schema) {
            $requestBodySchema->type = $parameters[0]->schema->type;
        }

        if (! $result->schemaName) {
            return $requestBodySchema->type;
        }

        $requestBodySchema->type->setDescription($result->description ?: '');

        $schemaName = $result->schemaName;
        $components = $this->openApiTransformer->getComponents();

        // The same request may have different rules depending on the HTTP method,
        // so it gets a method-prefixed schema when the rules do not match the stored one.
        if (
            $components->hasSchema($schemaName)
            && $components->getSchema($schemaName)->toArray() !== $requestBodySchema->toArray()
        ) {
            $schemaName = Str::studly(mb_strtolower($method)).$schemaName;
        }

        if (! $components->hasSchema($schemaName)) {
            $components->addSchema($schemaName, $requestBodySchema);
        }

        return new Reference('schemas', $schemaName, $components);
    }

    /**
     * @param  Collection<int, Type>  $schemas
     */
    protected function makeComposedRequestBodySchema(Collection $schemas): Type
    {
        if ($schemas->count() === 1) {
            return $schemas->first(); // @phpstan-ignore return.type
        }

        return (new AllOf)->setItems($schemas->all());
    }

    /**
     * @param  Collection<int, ParametersExtractionResult>  $schemalessResults
     */
    protected function mergeSchemalessRulesResults(Collection $schemalessResults): ParametersExtractionResult
    {
        return new ParametersExtractionResult(
            parameters: $this->convertDotNamedParamsToComplexStructures($schemalessResults->values()->flatMap->parameters->unique(fn ($p) => "$p->name.$p->in")->values()->all()),
        );
    }

    /**
     * @param  Parameter[]  $params
     * @return Parameter[]
     */
    protected function prepareQueryParams(array $params): array
    {
        return $this->unescapeEscapedDotNamedParameters(
            $this->config->get('flatten_deep_query_parameters', true)
                ? $this->convertDotNamedParamsToFlatQueryParams($params)
                : $this->convertDotNamedParamsToComplexStructures($params)
        );
    }

    /**
     * @param  Parameter[]  $params
     * @return Parameter[]
     */
    protected function convertDotNamedParamsToComplexStructures(array $params): array
    {
        return (new DeepParametersMerger(collect($params)))->handle();
    }

    /**
     * @param  Parameter[]  $params
     * @return Parameter[]
     */
    protected function convertDotNamedParamsToFlatQueryParams(array $params): array
    {
        return (new QueryParametersConverter(collect($params)))->handle();
    }

    /**
     * @param  Parameter[]  $params
     * @return Parameter[]
     */
    protected function unescapeEscapedDotNamedParameters(array $params): array
    {
        return array_map(fn ($p) => tap($p, fn (Parameter $p) => $p->setName(Str::replace('\\.', '.', $p->name))), $params);
    }

    /**
     * @param  Parameter[]  $bodyParams
     */
    protected function getMediaType(Operation $operation, RouteInfo $routeInfo, array $bodyParams): string
    {
        if (
            ($mediaTags = $routeInfo->phpDoc()->getTagsByName('@requestMediaType'))
            && ($mediaType = trim(Arr::first($mediaTags)->value->value ?? null))
        ) {
            return $mediaType;
        }

        $jsonMediaType = 'application/json';

        if ($operation->method === 'get') {
            return $jsonMediaType;
        }

        return $this->hasBinary($bodyParams) ? 'multipart/form-data' : $jsonMediaType;
    }

    /**
     * @param  Parameter[]  $bodyParams
     */
    protected function hasBinary(array $bodyParams): bool
    {
        return collect($bodyParams)->contains(function (Parameter $parameter) {
            // @todo: Use OpenApi document tree walker when ready
            $parameterString = json_encode($parameter->toArray(), JSON_THROW_ON_ERROR);

            return Str::contains($parameterString, '"contentMediaType":"application\/octet-stream"');
        });
    }

    /**
     * @return ParametersExtractionResult[]
     */
    private function extractParameters(Operation $operation, RouteInfo $routeInfo): array
    {
        $result = [];
        $diagnostics = $this->diagnostics;

        foreach ($this->config->parametersExtractors->all() as $extractorClass) {
            /** @var ParameterExtractor $extractor */
            $extractor = ContainerUtils::makeContextable($extractorClass, [
                GeneratorConfig::class => $this->config,
                TypeTransformer::class => $this->openApiTransformer,
                Operation::class => $operation,
                DiagnosticsCollector::class => $diagnostics,
                ProNudgeCollector::class => $this->proNudge,
                JsonApiQueryParameterFactory::class => new JsonApiQueryParameterFactory(
                    arraySerialization: $this->config->jsonApi->arraySerialization,
                ),
            ]);

            $result = $extractor->handle($routeInfo, $result);
        }

        return $result;
    }
}
