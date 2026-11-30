<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\Analyzer\Files;

class NestedClosurePropertyDefault
{
    public mixed $foo = static function ($callback = static function () {}) {};
}
