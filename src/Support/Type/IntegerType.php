<?php

namespace Fnematov\ScrambleLaravelData\Support\Type;

class IntegerType extends AbstractType
{
    public function isSame(Type $type)
    {
        return $type::class === static::class;
    }

    public function toString(): string
    {
        return 'int';
    }
}
