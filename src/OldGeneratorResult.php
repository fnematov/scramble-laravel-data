<?php

namespace Fnematov\ScrambleLaravelData;

use Fnematov\ScrambleLaravelData\Contracts\Diagnostics\Diagnostic;
use Fnematov\ScrambleLaravelData\Diagnostics\DiagnosticSeverity;
use Fnematov\ScrambleLaravelData\Diagnostics\GenericDiagnostic;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;
use Fnematov\ScrambleLaravelData\Support\ProNudge\ProNudgeCollector;
use Illuminate\Support\Collection;

/**
 * Adapts documentation cached by older Scramble versions to GeneratorResult.
 *
 * This backward-compatibility layer will be removed in a later release after
 * users have had time to rebuild their cache with `scramble:cache`.
 *
 * @internal
 */
class OldGeneratorResult extends GeneratorResult
{
    /** @param array<mixed, mixed> $oldSpec */
    public function __construct(
        private array $oldSpec,
    ) {}

    public function spec(OpenApiVersion $version = OpenApiVersion::V3_1): array
    {
        return $this->oldSpec;
    }

    public function openApi(): OpenApi
    {
        return new OpenApi('3.1.0');
    }

    public function diagnostics(): Collection
    {
        return collect([$this->staleCacheDiagnostic()]);
    }

    public function proNudge(): ProNudgeCollector
    {
        return new ProNudgeCollector;
    }

    private function staleCacheDiagnostic(): Diagnostic
    {
        return new GenericDiagnostic(
            DiagnosticSeverity::Warning,
            'A stale documentation cache is being used. Run `php artisan scramble:cache` to rebuild it',
        );
    }
}
