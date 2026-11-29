# 08 — Query Builder configured outside the route action

Status: not scheduled · Size: M–L · Package: `spatie/laravel-query-builder` (optional)

## Problem

In real applications the `QueryBuilder` configuration rarely sits in the controller method.
Scramble PRO documents query builders that are:

- a class extending `Spatie\QueryBuilder\QueryBuilder` and configured in its constructor
  (the Mailcoach pattern: `new EmailListSubscribersQuery($list)`);
- built in another method the action calls (`$this->query()`, a shared helper, an action class);
- injected into the action (`public function index(CompaniesQuery $query)`);
- created by a static factory on the subclass (`CompaniesQuery::make()`, PRO 0.9.19);
- configured over several statements without reassignment (PRO 0.9.10).

This package looks in one place only. `QueryBuilderParametersExtension::handle()`
(`src/Support/OperationExtensions/QueryBuilderParametersExtension.php:30–74`):

- requires a `StaticCall` to `QueryBuilder::for` inside `RouteInfo::actionNode()` (`:39–47`) —
  a `new` expression, an injected parameter or a helper call returns early;
- then collects every method call named `allowedFilters`/`allowedSorts`/`allowedIncludes`/
  `allowedFields` in the action body (`:51–59`) by name, without checking the receiver — a
  same-named method on an unrelated object is collected, and two builders in one action are merged.

Several statements on one variable already work (the body walk is flat), but only inside the action.

## Proposed behaviour

Input:

```php
class EmailListSubscribersQuery extends QueryBuilder
{
    public function __construct(EmailList $list)
    {
        parent::__construct(EmailListSubscriber::query()->where('email_list_id', $list->id));

        $this
            ->allowedSorts('created_at', 'email')
            ->allowedFilters(
                /** Fuzzy search by email and name. */
                AllowedFilter::custom('search', new FuzzyFilter(['email', 'first_name'])),
            );
    }
}

class SubscribersController
{
    public function index(EmailList $list)                    // case A: new in the action
    {
        return SubscriberData::collect((new EmailListSubscribersQuery($list))->paginate());
    }

    public function search(CompaniesQuery $query)              // case B: injected subclass
    {
        return CompanyData::collect($query->paginate());
    }

    public function recent()                                   // case C: helper method
    {
        return CompanyData::collect($this->companies()->paginate());
    }

    private function companies(): QueryBuilder
    {
        return QueryBuilder::for(Company::class)->allowedFilters('name');
    }
}
```

Expected: `GET /subscribers` documents `filter[search]` (with the description) and
`sort` (`created_at`, `-created_at`, `email`, `-email`); `GET /search` documents what
`CompaniesQuery`'s constructor allows; `GET /recent` documents `filter[name]`. The output shape
of each parameter is the one the in-action case already produces.

## Design

Replace the name-based walk with a **typed collection of builder configurations**.

1. **Find builder instances by type, not by name.** Use the action's inferred scope
   (`RouteInfo::getActionDefinition()`, `src/Support/RouteInfo.php:181–200`): register a
   `Support\IndexBuilders\QueryBuilderCallsBuilder implements IndexBuilder` in the default index
   builders (`src/ScrambleServiceProvider.php:256–268`, next to `PaginatorsCandidatesBuilder`).
   In `afterAnalyzedNode(Scope $scope, Node $node)` it records every `MethodCall` whose receiver
   type (`$scope->getType($node->var)`) is an instance of `Spatie\QueryBuilder\QueryBuilder` and
   whose name is one of `allowedFilters`, `allowedSorts`, `allowedIncludes`, `allowedFields`,
   `defaultSort`, `defaultSorts`, keyed by the tracked instance. This needs the receiver type, so
   it depends on spec 09's `QueryBuilder<TModel>` type (or at least on `for()`/`new` returning a
   `QueryBuilder` object type).
2. **Follow the configuration into other code** (one level by default):
   - `new X(...)` or a parameter typed `X` where `X` extends `QueryBuilder` → analyse
     `X::__construct` (and its parents up to `QueryBuilder`) with `MethodReflector::getAstNode()`
     (`src/Infer/Reflector/MethodReflector.php:69`) and collect `$this->allowed…()` calls.
   - `X::make()`/`X::for()` static factory on a subclass → same as `new X`.
   - a call on `$this` or a static call that returns a `QueryBuilder` → analyse that method body
     the same way; its configuration belongs to the returned instance.
   The upstream branch `dedoc/scramble:feat/interprocedural-query-and-request-tracking` (commits
   `55d405e`, `701ec6f`, `2110b1b`) adds `Infer\Query\CallQuery`/`InstanceQuery` with exactly this
   "calls from a directly called method, depth 0 or 1" API. Prefer porting or waiting for it over
   writing a second walker; if it is not merged when this spec is picked up, write a minimal
   depth-1 walker behind the same shape so the switch later is mechanical.
3. **Route to parameters.** `QueryBuilderParametersExtension` asks the collected configuration
   for the builder(s) that reach the response (the instance passed to `paginate`/`get`/
   `collect`), and documents only those. Two unrelated builders in one action are no longer merged.
4. **Fallback.** When no typed instance is found, keep today's literal walk so nothing that
   works now regresses.
5. **Config.** `scramble.query_builder.depth` (int, default `1`, max `2`): how many call levels
   are followed. No other key.

## Edge cases

- Constructor arguments that change the configuration (`if ($admin) $this->allowedFilters('x')`)
  — document the union of both branches; conditional filters get no `required` anyway.
- A subclass that overrides `allowedFilters()` itself — analyse the call into the override.
- Filter lists from class constants or methods (`->allowedFilters(self::FILTERS)`) — evaluate
  constant expressions with the `ConstExprEvaluator` used in `RulesNodes`
  (`src/Support/OperationExtensions/ParameterExtractor/RulesNodes.php:71`); method results stay
  unknown.
- A builder returned from a closure or a container binding (`app(CompaniesQuery::class)`) — the
  container call resolves to the class; treat as `new`.
- Recursion between helpers — the depth limit and a visited-set on method keys.

## Test plan

New `tests/Support/QueryBuilderOutsideActionTest.php`, stubs extended with a constructor that
accepts a subject and with `__construct`-time configuration.

1. Subclass configured in its constructor, created with `new` in the action → its filters and sorts.
2. The same subclass injected as an action parameter → same parameters.
3. Static factory on the subclass (`CompaniesQuery::make()`) → same parameters.
4. Helper method on the controller returning a configured builder → its filters.
5. Two builders in one action, only one returned → only the returned one's parameters.
6. An unrelated object with an `allowedFilters()` method in the action → not collected
   (regression for today's name matching).
7. Depth: a helper calling a helper with `depth = 1` → only the first level; with `2` → both.
8. Recursive helpers → terminates, no duplicate parameters.
9. Every existing `QueryBuilderParametersTest` case still passes unchanged.

## Size

M–L — an index builder, a depth-limited walker (or the upstream port), a rewrite of the
extension's collection step, ~9 tests.

## Risks

- Cost: analysing constructors and helpers on every route; cache per class/method in the walker,
  and skip routes whose action has no `QueryBuilder` type in scope.
- Porting an unmerged upstream API ties us to a branch that may change; keep the port behind a
  small internal interface.
- Type-based detection is only as good as inference: when the receiver type is unknown, the
  fallback keeps today's behaviour, so the result is never worse than now.

## Dependencies

- Spec 09 (the `QueryBuilder<TModel>` object type returned by `for()`/`new`) — needed for the
  receiver check in step 1.
- Optional: upstream interprocedural query API (see Design 2).
