<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\stubs;

class DeepChild extends Child
{
    public function __construct(string $bar, string $wow)
    {
        parent::__construct($bar, $wow, 'doesntmatter');
    }
}
