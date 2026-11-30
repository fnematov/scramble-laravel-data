<?php

namespace Fnematov\ScrambleLaravelData\RuleTransformers;

use Fnematov\ScrambleLaravelData\Contracts\AllRulesSchemasTransformer;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\UnknownType;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesExtractor\DeepParametersMerger;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\NormalizedRule;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\RuleTransformerContext;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\SchemaBag;
use Illuminate\Support\Str;

class DistinctRule implements AllRulesSchemasTransformer
{
    public function shouldHandle(NormalizedRule $rule): bool
    {
        return $rule->is('distinct');
    }

    public function transformAll(SchemaBag $schemaBag, NormalizedRule $rule, RuleTransformerContext $context): void
    {
        if (! $arrayField = $this->getContainingArrayField($context->field)) {
            return;
        }

        $schema = $schemaBag->get($arrayField) ?? new ArrayType;

        if ($schema instanceof UnknownType) {
            $schema = (new ArrayType)->addProperties($schema);
        }

        if (! $schema instanceof ArrayType) {
            return;
        }

        $schemaBag->set($arrayField, $schema->setUniqueItems(true));
    }

    private function getContainingArrayField(string $field): ?string
    {
        $parts = Str::of($field)->split(DeepParametersMerger::DOT_REGEX);

        if (! $lastWildcardKey = $parts->reverse()->search('*')) {
            return null;
        }

        return $parts->take($lastWildcardKey)->join('.');
    }
}
