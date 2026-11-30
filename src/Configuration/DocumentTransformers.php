<?php

namespace Fnematov\ScrambleLaravelData\Configuration;

use Fnematov\ScrambleLaravelData\Contracts\DocumentTransformer;
use Illuminate\Support\Arr;

class DocumentTransformers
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
     * @return (callable|class-string<DocumentTransformer>)[]
     */
    public function all(): array
    {
        $base = $this->transformers;

        return array_values(array_unique([
            ...$this->prepends,
            ...$base,
            ...$this->appends,
        ], SORT_REGULAR));
    }
}
