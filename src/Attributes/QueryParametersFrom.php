<?php

namespace Fnematov\ScrambleLaravelData\Attributes;

use Attribute;

/**
 * Query parameters an action reads from the request without taking them as an argument (an export reading the
 * filters of its list): one parameter per input property of the named Data class. On a Data class, they replace
 * that class's own parameters for every action taking it as its argument.
 */
#[Attribute(Attribute::IS_REPEATABLE | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::TARGET_CLASS)]
class QueryParametersFrom
{
    /**
     * @param  class-string<\Spatie\LaravelData\Data>  $class
     */
    public function __construct(
        public readonly string $class,
    ) {}
}
