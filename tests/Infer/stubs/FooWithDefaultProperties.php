<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\stubs;

class FooWithDefaultProperties
{
    public array $default = [
        // From comment
        'value',
        /**
         * From PHPDoc
         *
         * @var string
         */
        'foo' => 'bar',
    ];
}
