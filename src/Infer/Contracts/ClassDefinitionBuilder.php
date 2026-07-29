<?php

namespace Fnematov\ScrambleLaravelData\Infer\Contracts;

interface ClassDefinitionBuilder
{
    public function build(): ClassDefinition;
}
