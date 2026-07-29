<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesEvaluator;

use Fnematov\ScrambleLaravelData\Exceptions\RulesEvaluationException;

interface RulesEvaluator
{
    /**
     * @return array<string, RuleSet>
     *
     * @throws RulesEvaluationException
     */
    public function handle(): array;
}
