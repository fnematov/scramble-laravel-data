<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesEvaluator;

use Fnematov\ScrambleLaravelData\Diagnostics\DiagnosticsCollector;
use Fnematov\ScrambleLaravelData\Exceptions\RulesEvaluationException;
use Fnematov\ScrambleLaravelData\Infer\Reflector\ClassReflector;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter;

class ComposedFormRequestRulesEvaluator implements RulesEvaluator
{
    public function __construct(
        private PrettyPrinter $printer,
        private ClassReflector $classReflector,
        private string $method,
        private DiagnosticsCollector $diagnostics,
        private RouteInfo $routeInfo,
    ) {}

    public function handle(): array
    {
        // Temporarily use inferred types only, keeping runtime evaluators below for comparison.
        //        $type = ReferenceTypeResolver::getInstance()->resolve(
        //            $this->routeInfo->getScope(),
        //            new MethodCallReferenceType(new ObjectType($this->classReflector->className), 'rules', []),
        //        );
        //        $rules = (new TypeToRules)->evaluate($type);
        //
        //        return is_array($rules) ? $rules : [];

        $rulesMethod = $this->classReflector->getMethod('rules');
        $rulesMethodNode = $rulesMethod->getAstNode();

        /** @var Return_ $returnNodeStatement */
        $returnNodeStatement = (new NodeFinder)->findFirst(
            $rulesMethodNode ? [$rulesMethodNode] : [],
            fn ($node) => $node instanceof Return_ && $node->expr instanceof Array_
        );
        $returnNode = $returnNodeStatement?->expr ?? null;

        $formRequestDiagnostics = new DiagnosticsCollector;
        $nodeDiagnostics = new DiagnosticsCollector;

        $evaluators = [
            [new FormRequestRulesEvaluator($this->classReflector, $this->method, $formRequestDiagnostics), $formRequestDiagnostics],
            [new NodeRulesEvaluator($this->printer, $rulesMethodNode, $returnNode, $this->method, $this->classReflector->className, $rulesMethod->getFunctionLikeDefinition()->getScope(), $nodeDiagnostics, $this->routeInfo), $nodeDiagnostics],
        ];

        $exceptions = [];

        foreach ($evaluators as [$evaluator, $diagnostics]) {
            try {
                $rules = $evaluator->handle();
            } catch (\Throwable $e) {
                $exceptions[$evaluator::class] = $e;

                continue;
            }

            foreach ($diagnostics->all() as $diagnostic) {
                $this->diagnostics->reportOnce($diagnostic);
            }

            return $rules;
        }

        foreach ($evaluators as [, $diagnostics]) {
            foreach ($diagnostics->all() as $diagnostic) {
                $this->diagnostics->reportOnce($diagnostic);
            }
        }

        throw RulesEvaluationException::fromExceptions($exceptions)
            ->forClass($this->classReflector->className);
    }
}
