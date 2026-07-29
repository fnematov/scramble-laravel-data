<?php

namespace Fnematov\ScrambleLaravelData\Support\Type\Literal;

use Fnematov\ScrambleLaravelData\Support\Type\Contracts\LiteralType;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerType;

class LiteralIntegerType extends IntegerType implements LiteralType
{
    public int $value;

    public function __construct(int $value)
    {
        $this->value = $value;
    }

    public function getValue(): int
    {
        return $this->value;
    }

    public function toString(): string
    {
        return parent::toString()."($this->value)";
    }
}
