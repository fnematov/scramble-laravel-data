<?php

namespace Fnematov\ScrambleLaravelData\Attributes;

use Attribute;

/**
 * The request a client usually sends after this one; `$parameters` maps the next operation's parameters to
 * runtime expressions over this response (`$response.body#/data/id`), as an OpenAPI link does.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
class Next
{
    /**
     * @param  array<string, string>  $parameters
     */
    public function __construct(
        public string $route,
        public ?string $why = null,
        public array $parameters = [],
        public bool $inferred = false,
    ) {}
}
