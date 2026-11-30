<?php

namespace Fnematov\ScrambleLaravelData\Contracts;

use Fnematov\ScrambleLaravelData\Attributes\Before;
use Fnematov\ScrambleLaravelData\Attributes\InputFrom;
use Fnematov\ScrambleLaravelData\Attributes\Next;
use Fnematov\ScrambleLaravelData\Attributes\UserInput;
use Illuminate\Routing\Route;

/**
 * A catalog of endpoint relations kept outside the controllers, listed in `scramble.relations.providers`.
 */
interface RelationProvider
{
    /**
     * @return iterable<InputFrom|UserInput|Next|Before>
     */
    public function relations(Route $route): iterable;
}
