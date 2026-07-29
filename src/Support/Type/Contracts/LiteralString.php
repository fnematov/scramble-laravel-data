<?php

namespace Fnematov\ScrambleLaravelData\Support\Type\Contracts;

interface LiteralString extends LiteralType
{
    public function getValue(): string;
}
