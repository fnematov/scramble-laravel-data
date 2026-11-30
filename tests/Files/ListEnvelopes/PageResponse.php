<?php

namespace Fnematov\ScrambleLaravelData\Tests\Files\ListEnvelopes;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\LaravelData\Data;

/**
 * An application's own list envelope: `{data: [...], meta: {...}}`.
 *
 * @template TItem of Data
 * @template TTotals of Data
 */
final class PageResponse implements Responsable
{
    /**
     * @param  class-string<TItem>  $dataClass
     */
    private function __construct(private string $dataClass, private LengthAwarePaginator $paginator) {}

    /**
     * @template T of Data
     *
     * @param  class-string<T>  $dataClass
     * @return self<T, Data>
     */
    public static function of(string $dataClass, LengthAwarePaginator $paginator): self
    {
        return new self($dataClass, $paginator);
    }

    public function toResponse($request): JsonResponse
    {
        return new JsonResponse(['data' => $this->paginator->items(), 'meta' => ['total' => $this->paginator->total()]]);
    }
}
