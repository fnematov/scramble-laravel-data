<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses;

class AnnotatedBar extends AnnotatedFoo
{
    public function build()
    {
        return ['from' => 'bar'];
    }
}
