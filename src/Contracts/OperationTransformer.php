<?php

namespace Fnematov\ScrambleLaravelData\Contracts;

use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;

interface OperationTransformer
{
    public function handle(Operation $operation, RouteInfo $routeInfo);
}
