<?php

namespace Fnematov\ScrambleLaravelData\Configuration;

use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\AttributesParametersExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\FormRequestParametersExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\JsonApiResourceParametersExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\MethodCallsParametersExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\ParameterExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\PathParametersExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\ValidateCallParametersExtractor;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\LaravelDataParameterExtractor;
use Illuminate\Support\Arr;

class ParametersExtractors
{
    /** @var class-string<ParameterExtractor>[] */
    protected array $extractors = [];

    /** @var class-string<ParameterExtractor>[] */
    protected array $appends = [];

    /** @var class-string<ParameterExtractor>[] */
    protected array $prepends = [];

    /**
     * @param  class-string<ParameterExtractor>[]|class-string<ParameterExtractor>  $extractor
     * @return $this
     */
    public function append(array|string $extractor): self
    {
        $this->appends = array_merge(
            $this->appends,
            Arr::wrap($extractor)
        );

        return $this;
    }

    /**
     * @param  class-string<ParameterExtractor>[]|class-string<ParameterExtractor>  $extractor
     * @return $this
     */
    public function prepend(array|string $extractor): self
    {
        $this->prepends = array_merge(
            $this->prepends,
            Arr::wrap($extractor)
        );

        return $this;
    }

    /**
     * @param  class-string<ParameterExtractor>[]  $extractors
     * @return $this
     */
    public function use(array $extractors): self
    {
        $this->extractors = $extractors;

        return $this;
    }

    /**
     * @return class-string<ParameterExtractor>[]
     */
    public function all(): array
    {
        $base = $this->extractors ?: [
            PathParametersExtractor::class,
            LaravelDataParameterExtractor::class,
            FormRequestParametersExtractor::class,
            ValidateCallParametersExtractor::class,
            JsonApiResourceParametersExtractor::class,
        ];

        $defaultAppends = [
            MethodCallsParametersExtractor::class,
            AttributesParametersExtractor::class,
        ];

        return array_values(array_unique([
            ...$this->prepends,
            ...$base,
            ...$this->appends,
            ...$defaultAppends,
        ]));
    }
}
