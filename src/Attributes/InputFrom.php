<?php

namespace Fnematov\ScrambleLaravelData\Attributes;

use Attribute;

/**
 * A request field whose value comes from another endpoint's response: `$route` is a route name, an
 * operationId or `METHOD /uri`, `$path` the response path the value is read from.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
class InputFrom
{
    public function __construct(
        public string $field,
        public string $route,
        public string $path = 'data[].id',
        public ?string $note = null,
        public bool $inferred = false,
    ) {}
}
