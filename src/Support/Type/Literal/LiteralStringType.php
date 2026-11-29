<?php

namespace Fnematov\ScrambleLaravelData\Support\Type\Literal;

use Fnematov\ScrambleLaravelData\Support\Type\Contracts\LiteralString;
use Fnematov\ScrambleLaravelData\Support\Type\StringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

class LiteralStringType extends StringType implements LiteralString
{
    public string $value;

    public function __construct(string $value)
    {
        $this->value = $value;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function isSame(Type $type)
    {
        return $type instanceof static && $type->value === $this->value;
    }

    public function toString(): string
    {
        return parent::toString()."($this->value)";
    }
}
