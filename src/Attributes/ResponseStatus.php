<?php

namespace Fnematov\ScrambleLaravelData\Attributes;

use Attribute;

/**
 * The status a Laravel Data response is sent with when it is not the one laravel-data picks (200, or 201
 * for a POST): on the Data class for every route that returns it, on the controller method for that route.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION)]
class ResponseStatus
{
    public function __construct(
        public readonly int $status,
    ) {}
}
