<?php

namespace Fnematov\ScrambleLaravelData\Support\Generator\Types;

class IntegerType extends NumberType
{
    public function __construct()
    {
        parent::__construct('integer');
    }
}
