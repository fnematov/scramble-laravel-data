<?php

namespace Fnematov\ScrambleLaravelData\Support\IndexBuilders;

use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use PhpParser\Node;

/**
 * @template T of array<string, mixed>
 */
interface IndexBuilder
{
    public function afterAnalyzedNode(Scope $scope, Node $node): void;
}
