<?php

namespace Fnematov\ScrambleLaravelData\Infer\Flow;

use Closure;
use Fnematov\ScrambleLaravelData\Infer\Scope\NodeTypesResolver;
use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Infer\SimpleTypeGetters\BooleanNotTypeGetter;
use Fnematov\ScrambleLaravelData\Infer\SimpleTypeGetters\CastTypeGetter;
use Fnematov\ScrambleLaravelData\Infer\SimpleTypeGetters\ClassConstFetchTypeGetter;
use Fnematov\ScrambleLaravelData\Infer\SimpleTypeGetters\ConstFetchTypeGetter;
use Fnematov\ScrambleLaravelData\Infer\SimpleTypeGetters\ScalarTypeGetter;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayItemType_;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\BooleanType;
use Fnematov\ScrambleLaravelData\Support\Type\CallableStringType;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\OffsetAccessType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\CallableCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\NewCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\PropertyFetchReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\StaticMethodCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\SelfType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\Union;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;
use Fnematov\ScrambleLaravelData\Support\Type\VoidType;
use PhpParser\Node as PhpParserNode;
use PhpParser\Node\Expr;

/**
 * @internal
 */
class ExpressionTypeInferrer
{
    public function __construct(
        private Scope $scope,
        private NodeTypesResolver $nodeTypesResolver,
    ) {}

    /**
     * Ideally, `infer` should accept not Node but just expressions. @todo
     */
    public function infer(PhpParserNode $expr, Closure $variableTypeGetter): Type
    {
        if ($expr instanceof Expr\Variable && $expr->name === 'this') {
            return new SelfType($this->scope->classDefinition()?->name ?: 'unknown');
        }

        if ($expr instanceof Expr\Variable) {
            return $variableTypeGetter($expr);
        }

        $type = $this->nodeTypesResolver->getType($expr);

        if (! $type instanceof UnknownType) {
            return $type;
        }

        if ($this->nodeTypesResolver->hasType($expr)) { // For case when the unknown type was in node type resolver.
            return $type;
        }

        $nonCacheableType = match (true) {
            $expr instanceof PhpParserNode\Scalar => (new ScalarTypeGetter)($expr),
            $expr instanceof Expr\Cast => (new CastTypeGetter)($expr),
            $expr instanceof Expr\ConstFetch => (new ConstFetchTypeGetter)($expr),
            $expr instanceof Expr\Throw_ => new VoidType,
            $expr instanceof Expr\Ternary => Union::wrap([
                $this->infer($expr->if ?? $expr->cond, $variableTypeGetter),
                $this->infer($expr->else, $variableTypeGetter),
            ]),
            $expr instanceof Expr\BinaryOp\Coalesce => Union::wrap([
                $this->infer($expr->left, $variableTypeGetter),
                $this->infer($expr->right, $variableTypeGetter),
            ]),
            $expr instanceof Expr\Match_ => Union::wrap(array_map(
                fn (PhpParserNode\MatchArm $arm) => $this->infer($arm->body, $variableTypeGetter),
                $expr->arms,
            )),
            $expr instanceof Expr\ClassConstFetch => (new ClassConstFetchTypeGetter)($expr, $this->scope),
            $expr instanceof Expr\BinaryOp\Equal
            || $expr instanceof Expr\BinaryOp\Identical
            || $expr instanceof Expr\BinaryOp\NotEqual
            || $expr instanceof Expr\BinaryOp\NotIdentical
            || $expr instanceof Expr\BinaryOp\Greater
            || $expr instanceof Expr\BinaryOp\GreaterOrEqual
            || $expr instanceof Expr\BinaryOp\Smaller
            || $expr instanceof Expr\BinaryOp\SmallerOrEqual => new BooleanType,
            $expr instanceof Expr\BooleanNot => (new BooleanNotTypeGetter)($expr),
            default => null,
        };

        if ($nonCacheableType) {
            return $nonCacheableType;
        }

        $type = match (true) {
            $expr instanceof Expr\New_ => $this->inferNewCall($expr, $variableTypeGetter),
            $expr instanceof Expr\MethodCall => $this->inferMethodCall($expr, $variableTypeGetter),
            $expr instanceof Expr\StaticCall => $this->inferStaticCall($expr, $variableTypeGetter),
            $expr instanceof Expr\FuncCall => $this->inferFuncCall($expr, $variableTypeGetter),
            $expr instanceof Expr\PropertyFetch => $this->inferPropertyFetch($expr, $variableTypeGetter),
            /**
             * When `dim` is empty, it means that the context is setting – handling in AssignHandler.
             *
             * @see AssignHandler
             */
            $expr instanceof Expr\ArrayDimFetch && $expr->dim => new OffsetAccessType(
                $this->infer($expr->var, $variableTypeGetter),
                $this->infer($expr->dim, $variableTypeGetter),
            ),
            default => $type,
        };

        if (! $type instanceof UnknownType) {
            $this->nodeTypesResolver->setType($expr, $type);
        }

        return $type;
    }

    private function inferNewCall(Expr\New_ $expr, Closure $variableTypeGetter): Type
    {
        if (! $expr->class instanceof PhpParserNode\Name) {
            return new NewCallReferenceType(
                $this->infer($expr->class, $variableTypeGetter),
                $this->inferArgsTypes($expr->args, $variableTypeGetter),
            );
        }

        return new NewCallReferenceType(
            $expr->class->toString(),
            $this->inferArgsTypes($expr->args, $variableTypeGetter),
        );
    }

    private function inferMethodCall(Expr\MethodCall $expr, Closure $variableTypeGetter): Type
    {
        // Only string method names support.
        if (! $expr->name instanceof PhpParserNode\Identifier) {
            return new UnknownType;
        }

        $calleeType = $this->infer($expr->var, $variableTypeGetter);

        return new MethodCallReferenceType(
            $calleeType,
            $expr->name->name,
            $this->inferArgsTypes($expr->args, $variableTypeGetter),
        );
    }

    private function inferStaticCall(Expr\StaticCall $expr, Closure $variableTypeGetter): Type
    {
        // Only string method names support.
        if (! $expr->name instanceof PhpParserNode\Identifier) {
            return new UnknownType;
        }

        if (! $expr->class instanceof PhpParserNode\Name) {
            return new StaticMethodCallReferenceType(
                $this->infer($expr->class, $variableTypeGetter),
                $expr->name->name,
                $this->inferArgsTypes($expr->args, $variableTypeGetter),
            );
        }

        return new StaticMethodCallReferenceType(
            $expr->class->toString(),
            $expr->name->name,
            $this->inferArgsTypes($expr->args, $variableTypeGetter),
        );
    }

    private function inferFuncCall(Expr\FuncCall $expr, Closure $variableTypeGetter): Type
    {
        if ($expr->name instanceof PhpParserNode\Name) {
            return new CallableCallReferenceType(
                new CallableStringType($expr->name->toString()),
                $this->inferArgsTypes($expr->args, $variableTypeGetter),
            );
        }

        return new CallableCallReferenceType(
            $this->infer($expr->name, $variableTypeGetter),
            $this->inferArgsTypes($expr->args, $variableTypeGetter),
        );
    }

    private function inferPropertyFetch(Expr\PropertyFetch $expr, Closure $variableTypeGetter): Type
    {
        // Only string prop names support.
        if (! $name = ($expr->name->name ?? null)) {
            return new UnknownType('Cannot infer type of property fetch: not supported yet.');
        }

        return new PropertyFetchReferenceType(
            $this->infer($expr->var, $variableTypeGetter),
            $name,
        );
    }

    /**
     * @param  array<PhpParserNode\Arg|PhpParserNode\VariadicPlaceholder>  $args
     * @return array<string, Type>
     */
    private function inferArgsTypes(array $args, Closure $variableTypeGetter): array
    {
        return collect($args)
            ->filter(fn ($arg) => $arg instanceof PhpParserNode\Arg)
            ->mapWithKeys(function (PhpParserNode\Arg $arg, $index) use ($variableTypeGetter) {
                $type = $this->infer($arg->value, $variableTypeGetter);
                if ($parsedPhpDoc = $arg->getAttribute('parsedPhpDoc')) {
                    $type->setAttribute('docNode', $parsedPhpDoc);
                }

                if (! $arg->unpack) {
                    return [$arg->name ? $arg->name->name : $index => $type];
                }

                if (! $type instanceof ArrayType && ! $type instanceof KeyedArrayType) {
                    return [$arg->name ? $arg->name->name : $index => $type]; // falling back, but not sure if we should. Maybe some DTO is needed to represent unpacked arg type?
                }

                if ($type instanceof ArrayType) {
                    /*
                     * For example, when passing something that is array, but shape is unknown
                     * $a = foo(...array_keys($bar));
                     */
                    return [$arg->name ? $arg->name->name : $index => $type]; // falling back, but not sure if we should. Maybe some DTO is needed to represent unpacked arg type?
                }

                return collect($type->items)
                    ->mapWithKeys(fn (ArrayItemType_ $item, $i) => [
                        $item->key ?: $index + $i => $item->value,
                    ])
                    ->all();
            })
            ->all();
    }
}
