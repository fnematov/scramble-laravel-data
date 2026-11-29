<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions;

use Fnematov\ScrambleLaravelData\Extensions\OperationExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralIntegerType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\NodeFinder;
use Throwable;

/**
 * Documents the query parameters spatie/laravel-query-builder reads for a route whose action builds a
 * `QueryBuilder::for(...)`: one `filter[name]` per allowed filter, and `sort`, `include` and `fields[...]`
 * as comma-separated lists of what the action allows. Read from the action's source, so the package is
 * not required; names that are not literals are skipped.
 */
class QueryBuilderParametersExtension extends OperationExtension
{
    private const QUERY_BUILDER_CLASS = 'Spatie\QueryBuilder\QueryBuilder';

    private const INVALID_QUERY_EXCEPTIONS = [
        'allowedFilters' => 'Spatie\QueryBuilder\Exceptions\InvalidFilterQuery',
        'allowedSorts' => 'Spatie\QueryBuilder\Exceptions\InvalidSortQuery',
        'allowedIncludes' => 'Spatie\QueryBuilder\Exceptions\InvalidIncludeQuery',
        'allowedFields' => 'Spatie\QueryBuilder\Exceptions\InvalidFieldQuery',
    ];

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        if (! class_exists(self::QUERY_BUILDER_CLASS) || ! $actionNode = $routeInfo->actionNode()) {
            return;
        }

        $finder = new NodeFinder;

        /** @var StaticCall|null $for */
        $for = $finder->findFirst($actionNode, fn (Node $node) => $node instanceof StaticCall
            && $node->class instanceof Node\Name
            && is_a($node->class->toString(), self::QUERY_BUILDER_CLASS, true)
            && $node->name instanceof Node\Identifier
            && $node->name->toString() === 'for');

        if (! $for) {
            return;
        }

        $allowed = ['allowedFilters' => [], 'allowedSorts' => [], 'allowedIncludes' => [], 'allowedFields' => []];

        foreach ($finder->findInstanceOf($actionNode, MethodCall::class) as $call) {
            $method = $call->name instanceof Node\Identifier ? $call->name->toString() : null;

            if ($method !== null && array_key_exists($method, $allowed)) {
                foreach ($call->getArgs() as $arg) {
                    array_push($allowed[$method], ...$this->names($arg->value));
                }
            }
        }

        $parameters = [
            ...$this->filters($allowed['allowedFilters']),
            ...$this->list('sort', $this->sorts($allowed['allowedSorts']), 'Comma-separated sort fields; prefix a field with `-` to sort descending.'),
            ...$this->list('include', array_column($allowed['allowedIncludes'], 0), 'Comma-separated relations to include.'),
            ...$this->fields(array_column($allowed['allowedFields'], 0), $this->table($for)),
        ];

        $existing = array_map(fn ($parameter) => $parameter instanceof Parameter ? $parameter->name : null, $operation->parameters);

        $operation->addParameters(array_values(array_filter(
            $parameters,
            fn (Parameter $parameter) => ! in_array($parameter->name, $existing, true),
        )));

        $this->addInvalidQueryResponses($operation, array_keys(array_filter($allowed)));
    }

    /**
     * Query Builder rejects a filter, sort, include or field the action does not allow with a 400; the response is
     * the one Scramble (or `scramble.errors`) documents for its exception.
     *
     * @param  list<string>  $allowedMethods
     */
    private function addInvalidQueryResponses(Operation $operation, array $allowedMethods): void
    {
        foreach ($allowedMethods as $method) {
            $exception = self::INVALID_QUERY_EXCEPTIONS[$method] ?? null;

            if ($exception === null || ! class_exists($exception)) {
                continue;
            }

            if ($response = $this->openApiTransformer->toResponse(new Generic($exception, [new LiteralIntegerType(400)]))) {
                $operation->addResponseOnce($response);
            }
        }
    }

    /**
     * @return list<array{string, string|null}> name and the Allowed* factory it came from
     */
    private function names(Node\Expr $expression): array
    {
        if ($expression instanceof Node\Scalar\String_) {
            return [[$expression->value, null]];
        }

        if ($expression instanceof Node\Expr\Array_) {
            $names = [];

            foreach ($expression->items as $item) {
                array_push($names, ...$this->names($item->value));
            }

            return $names;
        }

        if (
            $expression instanceof StaticCall
            && $expression->name instanceof Node\Identifier
            && ($first = $expression->getArgs()[0]->value ?? null) instanceof Node\Scalar\String_
        ) {
            return [[$first->value, $expression->name->toString()]];
        }

        return [];
    }

    /**
     * @param  list<array{string, string|null}>  $filters
     * @return list<Parameter>
     */
    private function filters(array $filters): array
    {
        $parameterName = $this->parameterName('filter');

        return array_map(fn (array $filter) => Parameter::make("{$parameterName}[{$filter[0]}]", 'query')
            ->description(match ($filter[1]) {
                null, 'partial' => "Partial match on `{$filter[0]}`.",
                'exact' => "Exact match on `{$filter[0]}`.",
                'beginsWithStrict' => "Begins with `{$filter[0]}`.",
                'endsWithStrict' => "Ends with `{$filter[0]}`.",
                'scope' => "The `{$filter[0]}` scope.",
                'trashed' => 'Include trashed records: `with` or `only`.',
                default => "Filter on `{$filter[0]}`.",
            })
            ->setSchema(Schema::fromType(new StringType)), $filters);
    }

    /**
     * @param  list<array{string, string|null}>  $sorts
     * @return list<string>
     */
    private function sorts(array $sorts): array
    {
        $values = [];

        foreach ($sorts as [$name]) {
            $name = ltrim($name, '-');
            array_push($values, $name, "-{$name}");
        }

        return array_values(array_unique($values));
    }

    /**
     * @param  list<string>  $fields
     * @return list<Parameter>
     */
    private function fields(array $fields, ?string $table): array
    {
        $byResource = [];

        foreach ($fields as $field) {
            $resource = str_contains($field, '.') ? Str::beforeLast($field, '.') : $table;

            if ($resource !== null) {
                $byResource[$resource][] = Str::afterLast($field, '.');
            }
        }

        $parameterName = $this->parameterName('fields');
        $parameters = [];

        foreach ($byResource as $resource => $names) {
            array_push($parameters, ...$this->list("{$parameterName}[{$resource}]", $names, "Comma-separated `{$resource}` fields to select."));
        }

        return $parameters;
    }

    /**
     * @param  list<string>  $values
     * @return list<Parameter>
     */
    private function list(string $name, array $values, string $description): array
    {
        if (! $values) {
            return [];
        }

        $name = in_array($name, ['sort', 'include'], true) ? $this->parameterName($name) : $name;

        return [Parameter::make($name, 'query')
            ->description($description)
            ->setSchema(Schema::fromType((new ArrayType)->setItems((new StringType)->enum(array_values(array_unique($values))))))
            ->setStyle('form')
            ->setExplode(false)];
    }

    /**
     * The query-builder package lets an application rename its parameters.
     */
    private function parameterName(string $default): string
    {
        $name = config("query-builder.parameters.{$default}", $default);

        return is_string($name) && $name !== '' ? $name : $default;
    }

    private function table(StaticCall $for): ?string
    {
        $subject = $for->getArgs()[0]->value ?? null;

        if (
            ! $subject instanceof Node\Expr\ClassConstFetch
            || ! $subject->class instanceof Node\Name
            || ! is_a($model = $subject->class->toString(), Model::class, true)
        ) {
            return null;
        }

        try {
            return (new $model)->getTable();
        } catch (Throwable) {
            return null;
        }
    }
}
