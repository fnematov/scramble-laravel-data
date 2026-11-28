<?php

namespace Fnematov\ScrambleLaravelData\RuleTransformers;

use Fnematov\ScrambleLaravelData\Contracts\RuleTransformer;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\MixedType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\NormalizedRule;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\RuleTransformerContext;

class AcceptedRule implements RuleTransformer
{
    public function shouldHandle(NormalizedRule $rule): bool
    {
        return $rule->is('accepted');
    }

    public function toSchema(Type $previous, NormalizedRule $rule, RuleTransformerContext $context): Type
    {
        return (new MixedType)
            ->addProperties($previous)
            ->enum(['yes', 'on', '1', 1, 'true', true]);
    }
}
