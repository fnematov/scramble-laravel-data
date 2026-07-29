<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesExtractor;

use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\RulesDocumentationRetriever;
use PhpParser\Node;

trait GeneratesParametersFromRules
{
    /**
     * @param  array<string, RuleSet>  $rules
     * @param  Node[]|RulesDocumentationRetriever  $rulesDocsRetriever
     * @return Parameter[]
     */
    private function makeParameters($rules, TypeTransformer $typeTransformer, array|RulesDocumentationRetriever $rulesDocsRetriever = [], string $in = 'query'): array
    {
        return (new RulesToParameters($rules, $rulesDocsRetriever, $typeTransformer, $in))->mergeDotNotatedKeys(false)->handle();
    }
}
