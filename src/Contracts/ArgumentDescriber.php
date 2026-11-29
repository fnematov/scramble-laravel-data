<?php

namespace Fnematov\ScrambleLaravelData\Contracts;

use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use ReflectionParameter;

/**
 * Documents what a controller argument of a given class brings to the operation: the parameters it reads
 * from the request, the responses it can fail with. Registered in `scramble.argument_describers` under the
 * argument's class; a subclass matches too.
 */
interface ArgumentDescriber
{
    public function describe(Operation $operation, RouteInfo $routeInfo, ReflectionParameter $parameter): void;
}
