<?php

namespace Fnematov\ScrambleLaravelData\Support\IndexBuilders;

use Fnematov\ScrambleLaravelData\Infer\Scope\Scope;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\PaginateMethodsReturnTypeExtension;
use PhpParser\Node;

/**
 * @phpstan-type PaginatorsCandidatesIndexBag array{scope?: Scope, paginatorCandidates?: (Node\Expr\StaticCall|Node\Expr\MethodCall)[]}
 *
 * @implements IndexBuilder<PaginatorsCandidatesIndexBag>
 */
class PaginatorsCandidatesBuilder implements IndexBuilder
{
    /**
     * @param  Bag<PaginatorsCandidatesIndexBag>  $bag
     */
    public function __construct(public readonly Bag $bag) {}

    public function afterAnalyzedNode(Scope $scope, Node $node): void
    {
        if (! $node instanceof Node\Expr\StaticCall && ! $node instanceof Node\Expr\MethodCall) {
            return;
        }

        if (! $node->name instanceof Node\Identifier) {
            return;
        }

        if (! in_array($node->name->name, PaginateMethodsReturnTypeExtension::PAGINATE_METHODS)) {
            return;
        }

        $existing = $this->bag->data['paginatorCandidates'] ?? [];

        $this->bag->set(
            'paginatorCandidates',
            [
                ...$existing,
                $node,
            ],
        );
        $this->bag->set('scope', $scope);
    }
}
