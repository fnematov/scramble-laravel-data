<?php

namespace Fnematov\ScrambleLaravelData\Attributes;

use Attribute;

/**
 * Where a Data property's value comes from, for every endpoint that takes the Data: `$route` is a route
 * name, an operationId or `METHOD /uri`, `$path` the response path the value is read from.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
class Source
{
    public function __construct(
        public string $route,
        public string $path = 'data[].id',
        public ?string $note = null,
    ) {}
}
