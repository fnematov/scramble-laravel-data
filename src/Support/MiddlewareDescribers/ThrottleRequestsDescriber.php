<?php

namespace Fnematov\ScrambleLaravelData\Support\MiddlewareDescribers;

use Fnematov\ScrambleLaravelData\Attributes\IgnoreResponse;
use Fnematov\ScrambleLaravelData\Contracts\MiddlewareDescriber;
use Fnematov\ScrambleLaravelData\Support\Generator\Header;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Str;

/**
 * A throttled route answers 429 with `Retry-After`, wherever the throttle is declared (route, controller or
 * middleware group). The 429 is the one Scramble or `scramble.errors` documents for ThrottleRequestsException;
 * it is added when the route's own middleware list did not show the throttle. A route can opt out.
 */
class ThrottleRequestsDescriber implements MiddlewareDescriber
{
    public function __construct(
        private TypeTransformer $openApiTransformer,
    ) {}

    public function describe(Operation $operation, RouteInfo $routeInfo, array $parameters): void
    {
        if ($this->excepted($routeInfo)) {
            return;
        }

        $response = $this->documented($operation);

        if (! $response) {
            $added = $this->openApiTransformer->toResponse(new ObjectType(ThrottleRequestsException::class));

            if (! $added) {
                return;
            }

            $operation->addResponseOnce($added);
            $response = $this->resolve($added);
        }

        if ($response && ! array_key_exists('Retry-After', $response->headers)) {
            $response->addHeader('Retry-After', new Header(
                description: 'Seconds to wait before retrying.',
                required: true,
                schema: Schema::fromType(new IntegerType),
            ));
        }
    }

    /**
     * A route whose 429 is not the documented error (a public endpoint the framework answers itself, say) opts out
     * with #[IgnoreResponse(429)] on its action or a route name or URI pattern in `scramble.throttle.except`.
     */
    private function excepted(RouteInfo $routeInfo): bool
    {
        foreach ($routeInfo->reflectionAction()?->getAttributes(IgnoreResponse::class) ?? [] as $attribute) {
            if ($attribute->newInstance()->matches(429)) {
                return true;
            }
        }

        $patterns = config('scramble.throttle.except', []);
        $patterns = is_array($patterns) ? array_values(array_filter($patterns, is_string(...))) : [];
        $name = $routeInfo->route->getName();

        return $patterns !== []
            && (Str::is($patterns, $routeInfo->route->uri()) || (is_string($name) && Str::is($patterns, $name)));
    }

    private function documented(Operation $operation): ?Response
    {
        foreach ($operation->responses ?? [] as $response) {
            $resolved = $this->resolve($response);

            if ($resolved && (string) $resolved->code === '429') {
                return $resolved;
            }
        }

        return null;
    }

    private function resolve(mixed $response): ?Response
    {
        if ($response instanceof Reference && $response->referenceType === 'responses') {
            try {
                $response = $response->resolve();
            } catch (\Throwable) {
                return null;
            }
        }

        return $response instanceof Response ? $response : null;
    }
}
