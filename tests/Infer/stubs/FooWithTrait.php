<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\stubs;

class FooWithTrait
{
    use BazTrait;

    public function something()
    {
        return 'wow';
    }
}
