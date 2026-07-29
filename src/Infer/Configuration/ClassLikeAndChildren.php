<?php

namespace Fnematov\ScrambleLaravelData\Infer\Configuration;

class ClassLikeAndChildren implements DefinitionMatcher
{
    public function __construct(public readonly string $class) {}

    public function matches(string $class): bool
    {
        return is_a($class, $this->class, true);
    }
}
