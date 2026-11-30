<?php

namespace Fnematov\ScrambleLaravelData\Contracts;

use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;

/**
 * Documents what a middleware adds to every route it runs on: headers it reads, responses it can answer with.
 * Registered in `scramble.middleware_describers` under the middleware's class or alias; route, controller and
 * group middleware all count.
 */
interface MiddlewareDescriber
{
    /**
     * @param  list<string>  $parameters  the middleware's parameters (`throttle:api,10` → `['api', '10']`)
     */
    public function describe(Operation $operation, RouteInfo $routeInfo, array $parameters): void;
}
