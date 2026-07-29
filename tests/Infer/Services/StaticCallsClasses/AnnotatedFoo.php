<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\Services\StaticCallsClasses;

class AnnotatedFoo
{
    public function fooMethod(): self
    {
        return $this;
    }

    public function build()
    {
        return ['from' => 'foo'];
    }
}
