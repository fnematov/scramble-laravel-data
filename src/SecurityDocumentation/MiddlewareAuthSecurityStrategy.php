<?php

namespace Fnematov\ScrambleLaravelData\SecurityDocumentation;

use Fnematov\ScrambleLaravelData\Configuration\OperationTransformers;
use Fnematov\ScrambleLaravelData\Configuration\SecurityDocumentationContext;
use Fnematov\ScrambleLaravelData\Contracts\SecurityDocumentationStrategy;
use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\SecurityScheme;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;

class MiddlewareAuthSecurityStrategy implements SecurityDocumentationStrategy
{
    private SecurityScheme $scheme;

    /**
     * @param  list<string>  $middleware
     */
    public function __construct(
        private array $middleware = ['auth', 'auth:*', Authenticate::class, Authenticate::class.':*'],
        ?SecurityScheme $scheme = null,
    ) {
        $this->scheme = $scheme ?? SecurityScheme::http('bearer');
    }

    public function configure(SecurityDocumentationContext $context): GeneratorConfig
    {
        $hasAuthenticatedRoutes = $context->routes->contains(
            fn (Route $route) => $this->routeHasMiddleware($route),
        );

        if (! $hasAuthenticatedRoutes) {
            return $context->config;
        }

        return $context->config
            ->withDocumentTransformers(function (OpenApi $openApi) {
                $openApi->secure($this->scheme);
            })
            ->withOperationTransformers(function (OperationTransformers $transformers) {
                $transformers->prepend(function (Operation $operation, RouteInfo $routeInfo): void {
                    if ($this->routeHasMiddleware($routeInfo->route)) {
                        return;
                    }

                    $operation->security = [];
                });
            });
    }

    private function routeHasMiddleware(Route $route): bool
    {
        return collect($route->gatherMiddleware())
            ->some(fn (string $middleware) => Str::is($this->middleware, $middleware));
    }
}
