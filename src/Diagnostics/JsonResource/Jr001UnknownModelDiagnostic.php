<?php

namespace Fnematov\ScrambleLaravelData\Diagnostics\JsonResource;

use Fnematov\ScrambleLaravelData\Diagnostics\AbstractDiagnostic;
use Fnematov\ScrambleLaravelData\Diagnostics\ClassContext;
use Fnematov\ScrambleLaravelData\Diagnostics\CodeLocation;
use Fnematov\ScrambleLaravelData\Diagnostics\DiagnosticSeverity;

class Jr001UnknownModelDiagnostic extends AbstractDiagnostic
{
    public static function forResource(string $resourceClass): self
    {
        return new self(
            DiagnosticSeverity::Warning,
            'Cannot infer the resource model',
            context: new ClassContext($resourceClass),
            codeLocation: CodeLocation::fromReflection(new \ReflectionClass($resourceClass)),
            tip: 'Add a `@mixin`, `@property`, or `@property-read` PHPDoc annotation to the resource class with the wrapped model type, or name the resource following Laravel conventions (e.g. `UserResource` → `App\\Models\\User`).',
        );
    }

    public function code(): string
    {
        return 'JR001';
    }

    public function shouldRenderCodeSnippet(): bool
    {
        return false;
    }
}
