<?php

namespace Fnematov\ScrambleLaravelData\Support\MiddlewareDescribers;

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

/**
 * A throttled route answers 429 with `Retry-After`, wherever the throttle is declared (route, controller or
 * middleware group). The 429 is the one Scramble or `scramble.errors` documents for ThrottleRequestsException;
 * it is added when the route's own middleware list did not show the throttle.
 */
class ThrottleRequestsDescriber implements MiddlewareDescriber
{
    public function __construct(
        private TypeTransformer $openApiTransformer,
    ) {}

    public function describe(Operation $operation, RouteInfo $routeInfo, array $parameters): void
    {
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
