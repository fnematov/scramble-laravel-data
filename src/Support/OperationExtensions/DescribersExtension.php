<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions;

use Fnematov\ScrambleLaravelData\Contracts\ArgumentDescriber;
use Fnematov\ScrambleLaravelData\Contracts\MiddlewareDescriber;
use Fnematov\ScrambleLaravelData\Extensions\OperationExtension;
use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\Support\ContainerUtils;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use ReflectionNamedType;

/**
 * Runs the describers registered in `scramble.middleware_describers` for the middleware a route runs
 * through (its own, its controller's and its groups', resolved the way the router resolves them) and in
 * `scramble.argument_describers` for the controller arguments of a registered class.
 */
class DescribersExtension extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $this->describeMiddleware($operation, $routeInfo);
        $this->describeArguments($operation, $routeInfo);
    }

    private function describeMiddleware(Operation $operation, RouteInfo $routeInfo): void
    {
        $describers = $this->setting('middleware_describers');

        if ($describers === []) {
            return;
        }

        // The HTTP kernel hands the router its middleware aliases and groups when it is built.
        app(HttpKernel::class);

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
                    $this->make($describerClass, MiddlewareDescriber::class)?->describe($operation, $routeInfo, $parameters);
                }
            }
        }
    }

    private function describeArguments(Operation $operation, RouteInfo $routeInfo): void
    {
        $describers = $this->setting('argument_describers');

        if ($describers === []) {
            return;
        }

        foreach ($routeInfo->reflectionAction()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();

            if (! $type instanceof ReflectionNamedType || $type->isBuiltin()) {
                continue;
            }

            foreach ($describers as $argumentClass => $describerClass) {
                if (is_a($type->getName(), $argumentClass, true)) {
                    $this->make($describerClass, ArgumentDescriber::class)?->describe($operation, $routeInfo, $parameter);
                }
            }
        }
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $contract
     * @return T|null
     */
    private function make(string $class, string $contract): ?object
    {
        if (! is_a($class, $contract, true)) {
            return null;
        }

        return ContainerUtils::makeContextable($class, [
            TypeTransformer::class => $this->openApiTransformer,
            GeneratorConfig::class => $this->config,
            Infer::class => $this->infer,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function setting(string $key): array
    {
        $value = $this->config->get($key, config("scramble.{$key}", []));

        return is_array($value) ? array_filter($value, fn ($describer, $target) => is_string($target) && is_string($describer) && class_exists($describer), ARRAY_FILTER_USE_BOTH) : [];
    }
}
