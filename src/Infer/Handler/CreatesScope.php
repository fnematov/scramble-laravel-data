<?php

namespace Fnematov\ScrambleLaravelData\Infer\Handler;

use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use PhpParser\Node;

interface CreatesScope
{
    public function createScope(Scope $scope, Node $node): Scope;
}
