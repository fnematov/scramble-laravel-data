<?php

namespace Fnematov\ScrambleLaravelData\Support\ProNudge;

use Illuminate\Support\Str;

/** @internal */
enum ProNudgeSignal: string
{
    case QueryBuilder = 'query_builder';

    public function description(int $count): string
    {
        $endpoints = $count.' '.Str::plural('endpoint', $count);

        return match ($this) {
            self::QueryBuilder => $count === 1
                ? '1 endpoint uses Spatie Query Builder'
                : "{$endpoints} use Spatie Query Builder",
        };
    }
}
