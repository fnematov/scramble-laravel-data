<?php

namespace Fnematov\ScrambleLaravelData\OpenApiVisitor;

use Fnematov\ScrambleLaravelData\AbstractOpenApiVisitor;
use Fnematov\ScrambleLaravelData\Diagnostics\DiagnosticsCollector;
use Fnematov\ScrambleLaravelData\OpenApiTraverser;
use Fnematov\ScrambleLaravelData\Scramble;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;

class SchemaEnforceVisitor extends AbstractOpenApiVisitor
{
    protected array $operationReferences = [];

    protected static array $handledReferences = [];

    public function __construct(
        private DiagnosticsCollector $diagnostics,
        private bool $throwExceptions = true,
    ) {}

    public static function flushHandledReferences(): void
    {
        static::$handledReferences = [];
    }

    public function popReferences()
    {
        return tap($this->operationReferences, fn () => $this->operationReferences = []);
    }

    public function enter($object, array $path = []): void
    {
        if ($object instanceof Reference) {
            if (array_key_exists($object->fullName, static::$handledReferences)) {
                return;
            }
            $this->operationReferences[] = $object;
            static::$handledReferences[$object->fullName] = true;
        }

        if ($object instanceof Type) {
            $this->validateSchema($object, $path);
        }
    }

    protected function validateSchema($object, $path): void
    {
        $pointer = implode('/', array_map(OpenApiTraverser::normalizeJsonPointerReferenceToken(...), $path));

        [$diagnostics, $exception] = Scramble::getSchemaValidator()->validate($object, $pointer);

        foreach ($diagnostics as $diagnostic) {
            $this->diagnostics->report($diagnostic);
        }

        if ($this->throwExceptions && $exception) {
            throw $exception;
        }
    }
}
