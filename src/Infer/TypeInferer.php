<?php

namespace Fnematov\ScrambleLaravelData\Infer;

use Fnematov\ScrambleLaravelData\Infer\Extensions\ExpressionExceptionExtension;
use Fnematov\ScrambleLaravelData\Infer\Extensions\ExpressionTypeInferExtension;
use Fnematov\ScrambleLaravelData\Infer\Extensions\InferExtension;
use Fnematov\ScrambleLaravelData\Infer\Handler\ArrayHandler;
use Fnematov\ScrambleLaravelData\Infer\Handler\ArrayItemHandler;
use Fnematov\ScrambleLaravelData\Infer\Handler\AssignHandler;
use Fnematov\ScrambleLaravelData\Infer\Handler\AssignOpHandler;
use Fnematov\ScrambleLaravelData\Infer\Handler\ClassHandler;
use Fnematov\ScrambleLaravelData\Infer\Handler\CreatesScope;
use Fnematov\ScrambleLaravelData\Infer\Handler\ExceptionInferringExtensions;
use Fnematov\ScrambleLaravelData\Infer\Handler\ExpressionTypeInferringExtensions;
use Fnematov\ScrambleLaravelData\Infer\Handler\FunctionLikeHandler;
use Fnematov\ScrambleLaravelData\Infer\Handler\IncrementDecrementHandler;
use Fnematov\ScrambleLaravelData\Infer\Handler\MethodCallHandler;
use Fnematov\ScrambleLaravelData\Infer\Handler\PhpDocHandler;
use Fnematov\ScrambleLaravelData\Infer\Handler\PropertyHandler;
use Fnematov\ScrambleLaravelData\Infer\Handler\ReturnHandler;
use Fnematov\ScrambleLaravelData\Infer\Handler\ThrowHandler;
use Fnematov\ScrambleLaravelData\Infer\Handler\UnsetHandler;
use Fnematov\ScrambleLaravelData\Infer\Scope\Index;
use Fnematov\ScrambleLaravelData\Infer\Scope\NodeTypesResolver;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Infer\Scope\ScopeContext;
use Fnematov\ScrambleLaravelData\Infer\Services\FileNameResolver;
use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;
use WeakMap;

class TypeInferer extends NodeVisitorAbstract
{
    private array $handlers;

    public WeakMap $scopes;

    /**
     * @param  InferExtension[]  $extensions
     */
    public function __construct(
        private Index $index,
        public readonly FileNameResolver $nameResolver,
        private ?Scope $scope = null,
        array $extensions = [],
        array $handlers = [],
    ) {
        $this->handlers = [
            new FunctionLikeHandler,
            new AssignHandler,
            new AssignOpHandler,
            new IncrementDecrementHandler,
            new MethodCallHandler,
            new UnsetHandler,
            new ClassHandler,
            new PropertyHandler,
            new ArrayHandler,
            new ArrayItemHandler,
            new ReturnHandler,
            new ThrowHandler,
            new ExpressionTypeInferringExtensions(array_values(array_filter(
                $extensions,
                fn ($ext) => $ext instanceof ExpressionTypeInferExtension,
            ))),
            new ExceptionInferringExtensions(array_values(array_filter(
                $extensions,
                fn ($ext) => $ext instanceof ExpressionExceptionExtension,
            ))),
            new PhpDocHandler,
            ...$handlers,
        ];

        $this->scopes = new WeakMap;
    }

    public function enterNode(Node $node)
    {
        $scope = $this->getOrCreateScope();

        foreach ($this->handlers as $handler) {
            if (! $handler->shouldHandle($node)) {
                continue;
            }

            if ($handler instanceof CreatesScope) {
                $this->scope = $handler->createScope($scope, $node);
                $this->scopes->offsetSet($node, $this->scope);
            }

            if (method_exists($handler, 'enter')) {
                $handler->enter($node, $this->scope);
            }
        }

        return null;
    }

    public function leaveNode(Node $node)
    {
        if ($node instanceof Node\Expr\CallLike && $this->scope) {
            $this->scope->calls[] = $node;
        }

        $shouldLeaveScope = false;

        foreach ($this->handlers as $handler) {
            if (! $handler->shouldHandle($node)) {
                continue;
            }

            if (method_exists($handler, 'leave')) {
                $handler->leave($node, $this->scope);
            }

            if ($handler instanceof CreatesScope) {
                $shouldLeaveScope = true;
            }
        }

        if ($shouldLeaveScope) {
            $this->scope = $this->scope->parentScope;
        }

        return null;
    }

    private function getOrCreateScope()
    {
        if (! isset($this->scope)) {
            $this->scope = new Scope(
                $this->index,
                new NodeTypesResolver,
                new ScopeContext,
                $this->nameResolver,
            );
        }

        return $this->scope;
    }

    public function getFunctionLikeScope(?Node $node): ?Scope
    {
        return $node ? $this->scopes->offsetGet($node) : null;
    }
}
