<?php

namespace Fnematov\ScrambleLaravelData\Contracts;

use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;

/**
 * The body every error response carries, registered once as `components.schemas.<name()>`.
 * `scramble.errors.envelope` takes a class implementing this, or any class Scramble documents itself (a Data class).
 */
interface ErrorEnvelope
{
    public function name(): string;

    public function schema(): Type;
}
