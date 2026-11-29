<?php

namespace Fnematov\ScrambleLaravelData\RuleTransformers;

use Fnematov\ScrambleLaravelData\Contracts\RuleTransformer;
use Fnematov\ScrambleLaravelData\Diagnostics\DiagnosticSeverity;
use Fnematov\ScrambleLaravelData\Diagnostics\GenericDiagnostic;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\NormalizedRule;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\PhpRegex;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\RuleTransformerContext;

class RegexRule implements RuleTransformer
{
    public function __construct(
        private ?TypeTransformer $openApiTransformer = null,
    ) {}

    public function shouldHandle(NormalizedRule $rule): bool
    {
        return $rule->is('regex');
    }

    public function toSchema(Type $previous, NormalizedRule $rule, RuleTransformerContext $context): Type
    {
        if (! is_string($regex = $rule->getParameters()[0] ?? null)) {
            return $previous;
        }

        ['pattern' => $pattern, 'problem' => $problem] = PhpRegex::toPattern($regex);

        if ($problem !== null) {
            $this->openApiTransformer?->context->diagnostics->report(new GenericDiagnostic(
                DiagnosticSeverity::Warning,
                ($context->field !== '' ? "{$context->field}: " : '').$problem.'.',
            ));
        }

        return $pattern !== null ? $previous->pattern($pattern) : $previous;
    }
}
