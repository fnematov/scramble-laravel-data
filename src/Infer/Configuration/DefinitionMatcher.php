<?php

namespace Fnematov\ScrambleLaravelData\Infer\Configuration;

interface DefinitionMatcher
{
    public function matches(string $class): bool;
}
