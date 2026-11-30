<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesEvaluator;

use Fnematov\ScrambleLaravelData\Support\Type\Type;

class RuleType
{
    public function __construct(
        public readonly Type $type,
    ) {}
}
