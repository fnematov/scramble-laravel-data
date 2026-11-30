<?php

namespace Fnematov\ScrambleLaravelData\Support\LaravelData;

use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Add this trait to your base Data class to enable list and paginated responses.
 *
 * Usage:
 *   return UserData::paginated(User::query()->paginate());
 *   return UserData::list(User::query()->get());
 *
 * @deprecated Return laravel-data's own `Data::collect()` (documented as its `{data, links, meta}` envelope)
 *             or declare your envelope in `scramble.laravel_data.list_envelopes`. Removed in the next major.
 */
trait HasPaginatedResponse
{
    public static function paginated(LengthAwarePaginator $paginator): DataPaginatedResponse
    {
        return DataPaginatedResponse::from(static::class, $paginator);
    }

    public static function list(iterable $items): DataListResponse
    {
        return DataListResponse::from(static::class, $items);
    }
}
