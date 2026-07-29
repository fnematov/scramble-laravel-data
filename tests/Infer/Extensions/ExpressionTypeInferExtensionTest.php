<?php

use Fnematov\ScrambleLaravelData\Infer\Extensions\ExpressionTypeInferExtension;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use PhpParser\Node\Expr;

it('uses expression type infer extension', function () {
    $extension = new class implements ExpressionTypeInferExtension
    {
        public function getType(Expr $node, Scope $scope): ?Type
        {
            if ($node instanceof Expr\MethodCall && $node->name->toString() === 'callWow') {
                return new LiteralStringType('wow');
            }

            return null;
        }
    };

    $type = analyzeClass(ExpressionTypeInferExtensionTest_Test::class, [$extension])
        ->getClassDefinition(ExpressionTypeInferExtensionTest_Test::class)
        ->getMethodDefinition('foo')
        ->type->getReturnType();

    expect($type->toString())->toBe('string(wow)');
});

class ExpressionTypeInferExtensionTest_Test
{
    public function foo()
    {
        return $this->callWow();
    }
}
