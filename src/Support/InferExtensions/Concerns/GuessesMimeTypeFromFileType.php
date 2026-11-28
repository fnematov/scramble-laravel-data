<?php

namespace Fnematov\ScrambleLaravelData\Support\InferExtensions\Concerns;

use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\TypeWalker;
use League\MimeTypeDetection\ExtensionMimeTypeDetector;

trait GuessesMimeTypeFromFileType
{
    protected function guessMimeTypeFromFileType(Type $fileType): ?string
    {
        $fileName = $this->guessFileNameFromType($fileType);

        if ($fileName && class_exists(ExtensionMimeTypeDetector::class)) {
            return (new ExtensionMimeTypeDetector)->detectMimeTypeFromPath($fileName);
        }

        return null;
    }

    protected function guessFileNameFromType(Type $fileType): ?string
    {
        $stringLiterals = (new TypeWalker)->findAll(
            $fileType,
            fn (Type $type) => $type instanceof LiteralStringType,
        );

        foreach (array_reverse($stringLiterals) as $stringLiteral) {
            if ($stringLiteral instanceof LiteralStringType && $this->isFileName($stringLiteral->value)) {
                return $stringLiteral->value;
            }
        }

        return null;
    }

    private function isFileName(string $value): bool
    {
        return (bool) preg_match('/^.*\.[^.]+$/', $value);
    }
}
