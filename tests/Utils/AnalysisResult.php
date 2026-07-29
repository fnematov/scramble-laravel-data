<?php

namespace Fnematov\ScrambleLaravelData\Tests\Utils;

use Fnematov\ScrambleLaravelData\Infer\Context;
use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\FunctionLikeDefinition;
use Fnematov\ScrambleLaravelData\Infer\Scope\Index;
use Fnematov\ScrambleLaravelData\Infer\Scope\NodeTypesResolver;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Infer\Scope\ScopeContext;
use Fnematov\ScrambleLaravelData\Infer\Services\FileNameResolver;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Infer\TypeInferer;
use Fnematov\ScrambleLaravelData\Infer\Visitors\PhpDocResolver;
use PhpParser;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;

class AnalysisResult
{
    public function __construct(public Index $index) {}

    public function getClassDefinition(string $string): ?ClassDefinition
    {
        return $this->index->getClassDefinition($string);
    }

    public function getFunctionDefinition(string $string): ?FunctionLikeDefinition
    {
        return $this->index->getFunctionDefinition($string);
    }

    public function getExpressionType(string $code)
    {
        $code = '<?php $a = '.$code.';';

        $fileAst = (new PhpParser\ParserFactory)->createForHostVersion()->parse($code);

        $index = $this->index;
        $traverser = new NodeTraverser;
        $traverser->addVisitor($nameResolver = new NameResolver);
        $traverser->addVisitor(new PhpDocResolver(
            $nameResolver = new FileNameResolver($nameResolver->getNameContext()),
        ));
        $traverser->addVisitor(new TypeInferer(
            $index,
            $nameResolver,
            $scope = new Scope($index, new NodeTypesResolver, new ScopeContext, $nameResolver),
            Context::getInstance()->extensionsBroker->extensions,
        ));
        $traverser->traverse($fileAst);

        $unresolvedType = $scope->getType(
            new Node\Expr\Variable('a', [
                'startLine' => INF,
            ]),
        );

        return (new ReferenceTypeResolver($this->index))->resolve($scope, $unresolvedType)->setOriginal($unresolvedType);
    }
}
