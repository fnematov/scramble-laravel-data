<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\stubs;

trait BazTrait
{
    public $propBaz;

    public function methodBaz()
    {
        return 1;
    }

    public function methodInvokingFooTraitMethod()
    {
        return $this->something();
    }
}
