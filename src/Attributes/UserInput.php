<?php

namespace Fnematov\ScrambleLaravelData\Attributes;

use Attribute;

/**
 * A request field the user types in, so no endpoint is its source.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::IS_REPEATABLE)]
class UserInput
{
    public function __construct(
        public string $field,
        public ?string $note = null,
    ) {}
}
