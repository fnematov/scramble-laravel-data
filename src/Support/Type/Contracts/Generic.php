<?php

namespace Fnematov\ScrambleLaravelData\Support\Type\Contracts;

use Fnematov\ScrambleLaravelData\Support\Type\Type;

interface Generic
{
    /**
     * @return Type[]
     */
    public function getTypes(): array;
}
