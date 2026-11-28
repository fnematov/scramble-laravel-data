<?php

namespace Fnematov\ScrambleLaravelData\Infer\Definition;

use Fnematov\ScrambleLaravelData\Infer\Services\FileNameResolver;
use Fnematov\ScrambleLaravelData\Support\PhpDoc;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;

class PendingDocComment
{
    public function __construct(
        public string $docComment,
        public ?string $fileName = null,
        public ?string $declaringClass = null,
    ) {}

    public function resolve(): PhpDocNode
    {
        $fileName = $this->resolveFileName();

        return PhpDoc::parse(
            $this->docComment,
            $fileName ? FileNameResolver::createForFile($fileName) : null,
        );
    }

    private function resolveFileName(): ?string
    {
        if ($this->fileName) {
            return $this->fileName;
        }

        if ($this->declaringClass) {
            return $this->getDeclaringClassFile($this->declaringClass);
        }

        return null;
    }

    private function getDeclaringClassFile(string $declaringClass): ?string
    {
        if (! class_exists($declaringClass)) {
            return null;
        }

        try {
            $reflectionClass = new \ReflectionClass($declaringClass);

            return $reflectionClass->getFileName() ?: null;
        } catch (\Throwable) {
        }

        return null;
    }
}
