<?php

namespace Fnematov\ScrambleLaravelData\Contracts;

use Fnematov\ScrambleLaravelData\Support\RouteInfo;

/**
 * Decides the status of a Laravel Data response the way the application does at runtime, when neither
 * laravel-data's own rule nor #[ResponseStatus] knows it. Registered in `scramble.laravel_data.status_resolver`.
 */
interface ResponseStatusResolver
{
    /**
     * @param  class-string  $dataClass
     * @param  int  $status  the status found so far: #[ResponseStatus], else laravel-data's own
     * @return int|null null keeps `$status`
     */
    public function resolve(string $dataClass, RouteInfo $routeInfo, int $status): ?int;
}
