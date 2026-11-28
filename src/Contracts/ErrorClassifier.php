<?php

namespace Fnematov\ScrambleLaravelData\Contracts;

use Fnematov\ScrambleLaravelData\Support\Errors\ErrorClassification;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;

/**
 * Maps an exception the documentation found to the error the application answers it with, the same
 * way its exception renderer does. Registered in `scramble.errors.classifier`.
 */
interface ErrorClassifier
{
    /**
     * Null when the error cannot be known statically; `scramble.errors.unclassified` decides what is documented then.
     */
    public function classify(ObjectType $exception): ?ErrorClassification;
}
