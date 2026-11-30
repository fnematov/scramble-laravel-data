<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\StaticMethodCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\StaticMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\LaravelData\ListEnvelopes;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use ReflectionMethod;

/**
 * `ListResponse::of(ItemData::class, …)` of a configured list envelope returns `ListResponse<ItemData>`.
 */
class ListEnvelopeInferExtension implements StaticMethodReturnTypeExtension
{
    public function shouldHandle(string $name): bool
    {
        return ListEnvelopes::for($name) !== null;
    }

    public function getStaticMethodReturnType(StaticMethodCallEvent $event): ?Type
    {
        $callee = $event->getCallee();
        $callee = is_string($callee) ? $callee : $callee::class;
        $envelope = ListEnvelopes::for($callee);

        if (! $envelope || $event->name !== $envelope['factory'] || ! method_exists($callee, $envelope['factory'])) {
            return null;
        }

        $parameter = (new ReflectionMethod($callee, $envelope['factory']))->getParameters()[$envelope['data_arg']] ?? null;

        if (! $parameter) {
            return null;
        }

        return new Generic($callee, [$event->getArg($parameter->getName(), $envelope['data_arg'])]);
    }
}
