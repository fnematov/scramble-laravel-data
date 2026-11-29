<?php

namespace Fnematov\ScrambleLaravelData\Diagnostics\Schema;

use Fnematov\ScrambleLaravelData\Diagnostics\AbstractDiagnostic;
use Fnematov\ScrambleLaravelData\Diagnostics\ClassContext;
use Fnematov\ScrambleLaravelData\Diagnostics\CodeLocation;
use Fnematov\ScrambleLaravelData\Diagnostics\DiagnosticSeverity;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type as OpenApiType;

class Se001SchemaRuleFailedDiagnostic extends AbstractDiagnostic
{
    public static function forSchema(string $message, string $jsonPointer, OpenApiType $schema): self
    {
        /** @var string|null $originFile */
        $originFile = $schema->getAttribute('file');
        /** @var int|null $originLine */
        $originLine = $schema->getAttribute('line');

        return new self(
            DiagnosticSeverity::Error,
            $message,
            context: $originFile && class_exists($originFile) ? new ClassContext($originFile) : null,
            codeLocation: CodeLocation::from($originFile, $originLine),
            openApiLocation: $jsonPointer,
        );
    }

    public function code(): string
    {
        return 'SE001';
    }
}
