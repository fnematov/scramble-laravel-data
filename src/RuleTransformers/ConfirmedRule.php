<?php

namespace Fnematov\ScrambleLaravelData\RuleTransformers;

use Fnematov\ScrambleLaravelData\Contracts\AllRulesSchemasTransformer;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\NormalizedRule;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\RuleTransformerContext;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\SchemaBag;

class ConfirmedRule implements AllRulesSchemasTransformer
{
    public function shouldHandle(NormalizedRule $rule): bool
    {
        return $rule->is('confirmed');
    }

    public function transformAll(SchemaBag $schemaBag, NormalizedRule $rule, RuleTransformerContext $context): void
    {
        $explicitConfirmationName = $rule->parameters[0] ?? null;
        $confirmationField = is_string($explicitConfirmationName) ? $explicitConfirmationName : "{$context->field}_confirmation";

        $schemaBag->set(
            $confirmationField,
            clone $schemaBag->getOrFail($context->field),
        );
    }
}
