<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions;

use Fnematov\ScrambleLaravelData\Contracts\MiddlewareDescriber;
use Fnematov\ScrambleLaravelData\Extensions\OperationExtension;
use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\Support\ContainerUtils;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Illuminate\Routing\Router;

/**
 * Runs the describers registered in `scramble.middleware_describers` for the middleware a route runs
 * through: its own, its controller's and its groups', resolved the way the router resolves them.
 */
class DescribersExtension extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $describers = $this->setting('middleware_describers');

        if ($describers === []) {
            return;
        }

        $router = app(Router::class);
        $aliases = $router->getMiddleware();

        foreach ($router->gatherRouteMiddleware($routeInfo->route) as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            [$class, $arguments] = array_pad(explode(':', $middleware, 2), 2, '');
            $parameters = $arguments === '' ? [] : explode(',', $arguments);

            foreach ($describers as $key => $describerClass) {
                $target = $aliases[$key] ?? $key;

                if (is_string($target) && is_a($class, $target, true)) {
                    $this->describer($describerClass)?->describe($operation, $routeInfo, $parameters);
                }
            }
        }
    }

    private function describer(string $class): ?MiddlewareDescriber
    {
        if (! is_a($class, MiddlewareDescriber::class, true)) {
            return null;
        }

        return ContainerUtils::makeContextable($class, [
            TypeTransformer::class => $this->openApiTransformer,
            GeneratorConfig::class => $this->config,
            Infer::class => $this->infer,
        ]);
    }

    /**
     * @return array<string, class-string>
     */
    private function setting(string $key): array
    {
        $value = $this->config->get($key, config("scramble.{$key}", []));

        return is_array($value) ? array_filter($value, fn ($describer, $target) => is_string($target) && is_string($describer) && class_exists($describer), ARRAY_FILTER_USE_BOTH) : [];
    }
}
