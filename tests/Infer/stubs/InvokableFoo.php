<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\stubs;

class InvokableFoo
{
    public function __invoke($bar)
    {
        return $bar;
    }
}
