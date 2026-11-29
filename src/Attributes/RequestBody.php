<?php

namespace Fnematov\ScrambleLaravelData\Attributes;

use Attribute;

/**
 * The request body of an action that does not take it as an argument (a multipart import, a bulk action reading
 * its Data from the request): one attribute per content type, each naming the class that describes it. Declared
 * bodies replace the one inferred from the action. On a Data class, they document the body of every action taking
 * that class as its argument instead of the class's own schema (an input rebuilt from the body it is sent).
 */
#[Attribute(Attribute::IS_REPEATABLE | Attribute::TARGET_METHOD | Attribute::TARGET_FUNCTION | Attribute::TARGET_CLASS)]
class RequestBody
{
    /**
     * @param  class-string  $class  a Data class (documented as its request component) or any class Scramble documents
     */
    public function __construct(
        public readonly string $class,
        public readonly string $contentType = 'application/json',
        public readonly bool $required = true,
        public readonly ?string $description = null,
    ) {}
}
