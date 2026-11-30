<?php

namespace Fnematov\ScrambleLaravelData\Contracts;

use Fnematov\ScrambleLaravelData\Support\Examples\ExampleContext;

/**
 * Supplies an example value for one schema node of the document: a component property, a parameter, a request body
 * field or a response field. Providers are asked in the order of `scramble.examples.providers`; the first non-null
 * value that satisfies the node's own schema (type, format, enum, pattern, length, range) becomes its example.
 */
interface ExampleProvider
{
    /**
     * The example for the node, or null to let the next provider decide.
     */
    public function example(ExampleContext $context): mixed;
}
