<?php

namespace Fnematov\ScrambleLaravelData\Attributes;

use Attribute;

/**
 * Query parameters an action reads from the request without taking them as an argument (an export reading the
 * filters of its list): one parameter per input property of the named Data class.
 */
#[Attribute(Attribute::IS_REPEATABLE | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION)]
class QueryParametersFrom
{
    /**
     * @param  class-string<\Spatie\LaravelData\Data>  $class
     */
    public function __construct(
        public readonly string $class,
    ) {}
}
