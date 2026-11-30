<?php

namespace Fnematov\ScrambleLaravelData\Attributes;

use Attribute;

/**
 * A request a client usually sends before this one.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
class Before
{
    public function __construct(
        public string $route,
        public ?string $why = null,
    ) {}
}
