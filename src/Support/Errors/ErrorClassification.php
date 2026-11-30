<?php

namespace Fnematov\ScrambleLaravelData\Support\Errors;

use Fnematov\ScrambleLaravelData\Support\Generator\Header;

/**
 * One documented error: its status, its code (the name of its `components.responses` entry) and the
 * headers its response always carries (`Retry-After` on a 429, say).
 */
final class ErrorClassification
{
    /**
     * @param  array<string, Header>  $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly string $code,
        public readonly ?string $description = null,
        public readonly array $headers = [],
    ) {}
}
