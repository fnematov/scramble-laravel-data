<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\MethodCallEvent;
use Fnematov\ScrambleLaravelData\Infer\Extensions\MethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\Concerns\GuessesMimeTypeFromFileType;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralIntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\NullType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\StringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StorageResponseTypeInfer implements MethodReturnTypeExtension
{
    use GuessesMimeTypeFromFileType;

    public function shouldHandle(ObjectType $type): bool
    {
        return $type->isInstanceOf(FilesystemManager::class)
            || $type->isInstanceOf(Filesystem::class);
    }

    public function getMethodReturnType(MethodCallEvent $event): ?Type
    {
        $arguments = match ($event->name) {
            'download', 'response' => [
                $event->getArg('path', 0),
                $event->getArg('name', 1, new NullType),
                $event->getArg('headers', 2, new ArrayType),
            ],
            'serve' => [
                $event->getArg('path', 1),
                $event->getArg('name', 2, new NullType),
                $event->getArg('headers', 3, new ArrayType),
            ],
            default => null,
        };

        if (! $arguments) {
            return null;
        }

        [$file, $name, $headers] = $arguments;

        $responseType = new Generic(StreamedResponse::class, [
            new StringType,
            new LiteralIntegerType(200),
            $headers,
        ]);

        $responseType->setAttribute(
            'mimeType',
            $this->guessMimeTypeFromFileType($file)
                ?: $this->guessMimeTypeFromFileType($name)
                ?: 'application/octet-stream',
        );

        return $responseType;
    }
}
