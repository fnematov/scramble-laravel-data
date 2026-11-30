<?php

namespace Fnematov\ScrambleLaravelData\Support\Type\Literal;

use Fnematov\ScrambleLaravelData\Support\Type\BooleanType;
use Fnematov\ScrambleLaravelData\Support\Type\Contracts\LiteralType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

class LiteralBooleanType extends BooleanType implements LiteralType
{
    public bool $value;

    public function __construct(bool $value)
    {
        $this->value = $value;
    }

    public function getValue(): bool
    {
        return $this->value;
    }

    public function isSame(Type $type)
    {
        return $type instanceof static && $type->value === $this->value;
    }

    public function toString(): string
    {
        $value = $this->value ? 'true' : 'false';

        return parent::toString()."($value)";
    }
}
