<?php

namespace Fnematov\ScrambleLaravelData\Configuration;

use Fnematov\ScrambleLaravelData\Contracts\OperationTransformer;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\DeclaredRequestDataExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\DeprecationExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\DescribersExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ErrorResponsesExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\GlobalParametersExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\QueryBuilderParametersExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RelationsExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RequestBodyExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RequestEssentialsExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ResponseExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ResponseHeadersExtension;
use Illuminate\Support\Arr;

class OperationTransformers
{
    protected array $transformers = [];

    protected array $appends = [];

    protected array $prepends = [];

    /**
     * @param  array<mixed>|callable|string  $transformers
     */
    public function append(array|callable|string $transformers): static
    {
        $this->appends = array_merge(
            $this->appends,
            Arr::wrap($transformers)
        );

        return $this;
    }

    /**
     * @param  array<mixed>|callable|string  $transformers
     */
    public function prepend(array|callable|string $transformers): static
    {
        $this->prepends = array_merge(
            $this->prepends,
            Arr::wrap($transformers)
        );

        return $this;
    }

    /**
     * @param  array<mixed>  $transformers
     */
    public function use(array $transformers): static
    {
        $this->transformers = $transformers;

        return $this;
    }

    /**
     * @return list<callable|class-string<OperationTransformer>>
     */
    public function all(): array
    {
        $base = $this->transformers ?: [
            RequestEssentialsExtension::class,
            RequestBodyExtension::class,
            DeclaredRequestDataExtension::class,
            ErrorResponsesExtension::class,
            ResponseExtension::class,
            ResponseHeadersExtension::class,
            DeprecationExtension::class,
            QueryBuilderParametersExtension::class,
            DescribersExtension::class,
            GlobalParametersExtension::class,
            RelationsExtension::class,
        ];

        return array_values(array_unique([
            ...$this->prepends,
            ...$base,
            ...$this->appends,
        ], SORT_REGULAR));
    }
}
