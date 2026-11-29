<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions;

use Fnematov\ScrambleLaravelData\Attributes\IgnoreResponse;
use Fnematov\ScrambleLaravelData\Attributes\Response as ResponseAttribute;
use Fnematov\ScrambleLaravelData\Attributes\ResponseStatus;
use Fnematov\ScrambleLaravelData\Attributes\WithRelations;
use Fnematov\ScrambleLaravelData\Contracts\ResponseStatusResolver;
use Fnematov\ScrambleLaravelData\Extensions\OperationExtension;
use Fnematov\ScrambleLaravelData\Infer\Services\FileNameResolver;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\AnyOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Header;
use Fnematov\ScrambleLaravelData\Support\Generator\Link;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types as OpenApiTypes;
use Fnematov\ScrambleLaravelData\Support\JsonResource\AppliesWithRelationsAttributes;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\Union;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\LaravelDataTypeToSchema;
use Illuminate\Support\Collection;
use ReflectionAttribute;
use Spatie\LaravelData\Support\DataConfig;
use Spatie\LaravelData\Support\Partials\PartialType;

class ResponseExtension extends OperationExtension
{
    const HTTP_METHODS_WITHOUT_RESPONSE_BODY = ['head'];

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $inferredResponses = $this->collectInferredResponses($routeInfo);

        $responses = $this->applyResponsesAttributes($inferredResponses, $routeInfo);

        $responses = $this->applyIgnoreResponseAttributes($responses, $routeInfo);

        foreach ($responses as $response) {
            if (in_array($routeInfo->method, static::HTTP_METHODS_WITHOUT_RESPONSE_BODY)) {
                $response = $this->removeContentFromResponse($response);
            }

            $operation->addResponse($response);
        }

        $this->addLaravelDataPartials($operation, $responses);
    }

    /**
     * The include/exclude/only/except query parameters laravel-data reads for the response Data, as it allows them.
     *
     * @param  Collection<int, Response|Reference>  $responses
     */
    private function addLaravelDataPartials(Operation $operation, Collection $responses): void
    {
        $dataClasses = $responses
            ->map(fn ($response) => $response instanceof Response ? $response->getAttribute('laravelDataPartials') : null)
            ->filter(fn ($class) => is_string($class) && class_exists($class))
            ->unique();

        $className = $dataClasses->first();

        if ($dataClasses->count() !== 1 || ! is_string($className)) {
            return;
        }

        $dataClass = app(DataConfig::class)->getDataClass($className);
        $existing = array_map(fn ($parameter) => $parameter instanceof Parameter ? $parameter->name : null, $operation->parameters);

        foreach (PartialType::cases() as $partialType) {
            $allowed = $partialType->getAllowedPartials($dataClass);
            $name = $partialType->getRequestParameterName();

            if ($allowed === [] || in_array($name, $existing, true)) {
                continue;
            }

            $items = new OpenApiTypes\StringType;

            if ($allowed !== null && ! in_array('*', $allowed, true)) {
                $items->enum(array_values($allowed));
            }

            $operation->addParameters([
                Parameter::make($name, 'query')
                    ->description("Comma-separated lazy properties to {$partialType->getVerb()} in the response.")
                    ->setSchema(Schema::fromType((new OpenApiTypes\ArrayType)->setItems($items)))
                    ->setStyle('form')
                    ->setExplode(false),
            ]);
        }
    }

    /**
     * @return Collection<int, Response|Reference>
     */
    private function collectInferredResponses(RouteInfo $routeInfo): Collection
    {
        $returnType = $routeInfo->getReturnType();

        if (! $returnType) {
            return collect();
        }

        $returnTypes = $returnType instanceof Union
            ? $returnType->types
            : [$returnType];

        $responses = collect($returnTypes)
            ->map(fn (Type $returnType) => $this->applyResponseTypeModifyingAttributes($returnType, $routeInfo))
            ->merge($routeInfo->getActionType()->exceptions ?? [])
            ->map(function (Type $type) use ($routeInfo) {
                /*
                 * Any inline comments on the entire response type that are not originating in the controller,
                 * should not leak to the resulting documentation.
                 */
                $docSource = $type->getAttribute('docNode')?->getAttribute('sourceClass');

                if ($docSource && ($docSource !== $routeInfo->className())) {
                    $type->setAttribute('docNode', null);
                }

                return $type;
            })
            ->map($this->openApiTransformer->toResponse(...))
            ->filter()
            ->map(fn (Response|Reference $response) => $this->applyLaravelDataStatus($response, $routeInfo))
            ->unique(fn ($response) => ($response instanceof Response ? $response->code : 'ref').':'.json_encode($response->toArray()))
            ->values();

        [$responses, $references] = $responses->partition(fn ($r) => $r instanceof Response)->all();
        /** @var Collection<int, Response> $responses */
        /** @var Collection<int, Reference> $references */

        return $responses
            ->groupBy('code')
            ->map($this->mergeResponses(...))
            ->values()
            ->concat($references)
            ->values();
    }

    private function applyLaravelDataStatus(Response|Reference $response, RouteInfo $routeInfo): Response|Reference
    {
        $dataClass = $response instanceof Response ? $response->getAttribute('laravelDataClass') : null;

        if (is_string($dataClass) && class_exists($dataClass) && $response->code === 200) {
            $status = $this->declaredStatus($dataClass, $routeInfo)
                ?? LaravelDataTypeToSchema::responseStatus($dataClass, $routeInfo->method);

            $response->code = $this->statusResolver()?->resolve($dataClass, $routeInfo, $status) ?? $status;
        }

        return $response;
    }

    /**
     * @param  class-string  $dataClass
     */
    private function declaredStatus(string $dataClass, RouteInfo $routeInfo): ?int
    {
        $attribute = $routeInfo->reflectionAction()?->getAttributes(ResponseStatus::class)[0]
            ?? (new \ReflectionClass($dataClass))->getAttributes(ResponseStatus::class)[0]
            ?? null;

        return $attribute?->newInstance()->status;
    }

    private function statusResolver(): ?ResponseStatusResolver
    {
        $class = $this->config->get('laravel_data.status_resolver', config('scramble.laravel_data.status_resolver'));

        if (! is_string($class) || ! is_a($class, ResponseStatusResolver::class, true)) {
            return null;
        }

        return app($class);
    }

    private function applyResponseTypeModifyingAttributes(Type $returnType, RouteInfo $routeInfo): Type
    {
        if ($withRelationsAttributes = $this->getWithRelationsAttributes($routeInfo)) {
            return (new AppliesWithRelationsAttributes($this->infer->index))->apply($returnType, $withRelationsAttributes);
        }

        return $returnType;
    }

    /**
     * @return list<WithRelations>
     */
    private function getWithRelationsAttributes(RouteInfo $routeInfo): array
    {
        $attributes = $routeInfo->reflectionAction()?->getAttributes(WithRelations::class, ReflectionAttribute::IS_INSTANCEOF) ?: [];

        return array_map(
            fn (ReflectionAttribute $attribute) => $attribute->newInstance(),
            $attributes,
        );
    }

    /**
     * @param  Collection<int, Response|Reference>  $inferredResponses
     * @return Collection<int, Response|Reference>
     */
    private function applyResponsesAttributes(Collection $inferredResponses, RouteInfo $routeInfo): Collection
    {
        $responseAttributes = $routeInfo->reflectionAction()?->getAttributes(ResponseAttribute::class, ReflectionAttribute::IS_INSTANCEOF) ?: [];

        if (! count($responseAttributes)) {
            return $inferredResponses;
        }

        $withRelationsAttributes = $this->getWithRelationsAttributes($routeInfo);

        foreach ($responseAttributes as $responseAttribute) {
            $responseAttributeInstance = $responseAttribute->newInstance();

            $originalResponse = $inferredResponses
                ->map(fn (Response|Reference $r): Response => $r instanceof Reference ? $r->resolve() : $r)
                ->first(fn (Response $r) => $r->code === $responseAttributeInstance->status);

            $fileName = $routeInfo->reflectionAction()->getFileName();

            $newResponse = ResponseAttribute::toOpenApiResponse(
                $responseAttributeInstance,
                $originalResponse,
                $this->openApiTransformer,
                is_string($fileName) ? FileNameResolver::createForFile($fileName) : null,
                $withRelationsAttributes,
                $this->infer->index,
            );

            $responseHasChanged = ! $originalResponse
                || json_encode($newResponse->toArray(), JSON_THROW_ON_ERROR) !== json_encode($originalResponse->toArray(), JSON_THROW_ON_ERROR);

            if (! $responseHasChanged) {
                continue;
            }

            $inferredResponses = $inferredResponses
                ->map(function (Response|Reference $r) use ($responseAttributeInstance, $newResponse) {
                    $response = $r instanceof Reference ? $r->resolve() : $r;

                    /** @var Response $response */

                    return $response->code === $responseAttributeInstance->status ? $newResponse : $r;
                });

            if (! $originalResponse) {
                $inferredResponses->push($newResponse);
            }
        }

        return $inferredResponses;
    }

    /**
     * @param  Collection<int, Response|Reference>  $responses
     * @return Collection<int, Response|Reference>
     */
    private function applyIgnoreResponseAttributes(Collection $responses, RouteInfo $routeInfo): Collection
    {
        $ignoreAttributes = $routeInfo->reflectionAction()?->getAttributes(IgnoreResponse::class, ReflectionAttribute::IS_INSTANCEOF) ?: [];

        if (! count($ignoreAttributes)) {
            return $responses;
        }

        /** @var IgnoreResponse[] $ignoredResponses */
        $ignoredResponses = array_map(fn (ReflectionAttribute $a) => $a->newInstance(), $ignoreAttributes);

        return $responses
            ->reject(function (Response|Reference $r) use ($ignoredResponses) {
                $response = $r instanceof Reference ? $r->resolve() : $r;

                foreach ($ignoredResponses as $ignoredResponse) {
                    if ($ignoredResponse->matches($response->code)) {
                        return true;
                    }
                }

                return false;
            })
            ->values();
    }

    /**
     * @param  Collection<int, Response>  $responses
     */
    private function mergeResponses(Collection $responses): Response
    {
        if (count($responses) === 1) {
            /** @var Response $response */
            $response = $responses->first();

            return $response;
        }

        return tap(
            Response::make((int) $responses->first()?->code)
                ->setDescription(trim($responses->map->description->join("\n\n")))
                ->setLinks($this->mergeLinks($responses))
                ->setHeaders($this->mergeHeaders($responses)),
            fn (Response $r) => $this->addContentToResponse($r, $responses),
        );
    }

    /**
     * @param  Collection<int, Response>  $responses
     * @return array<string, Header|Reference>
     */
    private function mergeHeaders(Collection $responses): array
    {
        $headers = array_merge(...$responses->map->headers);

        foreach ($headers as $name => $header) {
            if ($responses->contains(fn (Response $response) => ! array_key_exists($name, $response->headers))) {
                $headers[$name] = $this->makeHeaderOptional($header);
            }
        }

        return $headers;
    }

    private function makeHeaderOptional(Header|Reference $header): Header|Reference
    {
        if ($header instanceof Reference) {
            $resolvedHeader = $header->resolve();

            if (! $resolvedHeader instanceof Header) {
                return $header;
            }

            $header = $resolvedHeader;
        }

        return (clone $header)->setRequired(null);
    }

    /**
     * @param  Collection<int, Response>  $responses
     * @return array<string, Link|Reference>
     */
    private function mergeLinks(Collection $responses): array
    {
        return array_merge(...$responses->map->links);
    }

    /**
     * @param  Collection<int, Response>  $responses
     * @return array<string, Schema|Reference>
     */
    private function mergeContent(Collection $responses): array
    {
        /** @var Collection<string, Collection<int, Reference|Schema>> $contentCollections */
        $contentCollections = collect();

        foreach ($responses as $r) {
            foreach ($r->content as $typeName => $content) {
                if (! $contentCollections->has($typeName)) {
                    $contentCollections->offsetSet($typeName, collect());
                }
                $contentCollections->get($typeName)?->push($content);
            }
        }

        return $contentCollections
            ->map(function (Collection $schemas) {
                $types = $schemas
                    ->map(function (Schema|Reference $s) {
                        return $s instanceof Reference ? $s->resolve()->type : $s->type;
                    })
                    /*
                     * Empty response body can happen, and in case it is going to be grouped
                     * by status, it should become an empty string.
                     */
                    ->map(fn ($type) => $type ?: new OpenApiTypes\StringType)
                    ->unique(fn ($type) => json_encode($type->toArray()))
                    ->values()
                    ->all();

                return Schema::fromType(count($types) > 1 ? (new AnyOf)->setItems($types) : $types[0]);
            })
            ->all();
    }

    /**
     * @param  Collection<int, Response>  $responses
     */
    private function addContentToResponse(Response $r, Collection $responses): void
    {
        $mergedContentTypes = $this->mergeContent($responses);

        foreach ($mergedContentTypes as $type => $mergedContent) {
            $r->setContent($type, $mergedContent);
        }
    }

    private function removeContentFromResponse(Response|Reference $response): Response
    {
        if ($response instanceof Reference) {
            $response = clone $response->resolve();
        }

        /** @var Response $response */
        $response->content = [];

        return $response;
    }
}
