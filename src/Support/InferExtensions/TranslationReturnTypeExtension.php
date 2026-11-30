<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\FunctionCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\FunctionReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\Type\StringType;
use Fnematov\ScrambleLaravelData\Support\Type\TranslatedStringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

class TranslationReturnTypeExtension implements FunctionReturnTypeExtension
{
    public function shouldHandle(string $name): bool
    {
        return $name === '__';
    }

    public function getFunctionReturnType(FunctionCallEvent $event): ?Type
    {
        if (count($event->arguments) === 0) {
            return null;
        }

        if (count($event->arguments) >= 2) {
            return new StringType;
        }

        return new TranslatedStringType($event->getArg('key', 0));
    }
}
