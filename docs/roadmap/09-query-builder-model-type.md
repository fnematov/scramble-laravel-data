# 09 — Query Builder model type and response inference

Status: not scheduled · Size: M · Package: `spatie/laravel-query-builder` (optional)

## Problem

`QueryBuilder` wraps an Eloquent builder and forwards every unknown call to it (`ForwardsCalls`).
Scramble PRO (0.9.0) infers the model behind it, so

```php
return QueryBuilder::for(Appointment::class)->allowedFilters('status')->get()->toResourceCollection();
```

is documented as a collection of `AppointmentResource`, and `allowedFields` is documented as
`fields[appointments]` from the model's table whatever the builder was created from.

This package has no inference for `QueryBuilder` at all:

- No infer extension or class-definition extension targets `Spatie\QueryBuilder\QueryBuilder`
  (default list: `src/ScrambleServiceProvider.php:200–224`). The return type of
  `QueryBuilder::for(...)` is whatever the package's signature says (`static`), and
  `->get()`, `->paginate()`, `->first()` are unknown magic calls, so the response degrades to an
  unknown type unless it is wrapped in something typed (`XData::collect(...)` still works because
  the Data class carries the type).
- `QueryBuilderParametersExtension::table()` (`src/Support/OperationExtensions/QueryBuilderParametersExtension.php:198–215`)
  finds the table only when the subject is a `Model::class` literal; `QueryBuilder::for(Post::query())`,
  `QueryBuilder::for($user->posts())` or `QueryBuilder::for('posts')` lose `fields[…]` for
  non-dotted fields.

## Proposed behaviour

| Code | Documented response |
|---|---|
| `QueryBuilder::for(Post::class)->get()` | array of `Post` (model schema, as for `Post::query()->get()`) |
| `QueryBuilder::for(Post::class)->paginate()` | `LengthAwarePaginator` of `Post` |
| `QueryBuilder::for(Post::class)->cursorPaginate()` | `CursorPaginator` of `Post` |
| `QueryBuilder::for(Post::class)->first()` / `firstOrFail()` | `Post` (nullable for `first`) |
| `QueryBuilder::for(Post::class)->get()->toResourceCollection()` | collection of `PostResource` |
| `QueryBuilder::for(Post::query()->where(...))->paginate()` | same as the `Post::class` form |
| `QueryBuilder::for($user->posts())->get()` | array of `Post` (relation's related model) |
| `PostData::collect(QueryBuilder::for(Post::class)->paginate())` | unchanged (already correct) |

And `allowedFields('id', 'title')` on any of these subjects documents `fields[posts]`.

## Design

1. **Give the class a model template.** `Support\InferExtensions\AfterQueryBuilderDefinitionCreatedExtension
   implements AfterClassDefinitionCreatedExtension`, `shouldHandle` = `Spatie\QueryBuilder\QueryBuilder`
   or a subclass, adds a `TModel` template like `AfterEloquentBuilderDefinitionCreatedExtension`
   does for `Builder` (`src/Support/InferExtensions/AfterEloquentBuilderDefinitionCreatedExtension.php:19–34`).
2. **Type `for()` and `new`.** `QueryBuilderInferExtension implements StaticMethodReturnTypeExtension,
   MethodReturnTypeExtension`:
   - `QueryBuilder::for($subject)` and `new QueryBuilder($subject)` →
     `Generic(QueryBuilder::class, [TModel])` where `TModel` is read from the subject:
     `GenericClassStringType<M>` (`M::class`) → `M`; `Generic(Builder, [M])` → `M`;
     a `Relation` generic → its related model; a table-name string → unknown (`TModel` stays a
     template; no response inference, but nothing breaks).
   - For a subclass, the model comes from its `parent::__construct(...)` argument when that is
     analysable (spec 08 walks constructors); otherwise from a `@extends QueryBuilder<M>` PHPDoc.
3. **Forward unknown calls.** In `getMethodReturnType`: fluent configuration methods
   (`allowed*`, `default*`, any method declared on `QueryBuilder` returning `static`/`$this`)
   return the same generic; every other call is forwarded to `Generic(ModelBuilderTypeResolver::resolveClass(M), [M])`
   and its return type reused — the same move `EloquentBuilderExtension::forwardRelationCallToRelatedModelBuilder()`
   makes for relations (`src/Support/InferExtensions/EloquentBuilderExtension.php:62–80`). The
   existing `PaginateMethodsReturnTypeExtension` and `TransformsToResourceCollectionExtension`
   then apply unchanged.
4. **Table for fields.** `QueryBuilderParametersExtension::table()` asks the inferred type of the
   `for()` call (via the action scope) for `TModel` and calls `getTable()` on it; the literal
   `Model::class` path stays as the fallback.
5. **Package optional.** Every extension checks `class_exists(QueryBuilder::class)` first, as the
   current parameter extension does (`:32`). No config key.

## Edge cases

- Custom Eloquent builder classes (`newEloquentBuilder`) — `ModelBuilderTypeResolver` already
  maps a model to its builder class; reuse it.
- Scopes and dynamic `where…` calls forwarded through `QueryBuilder` must keep returning the
  QueryBuilder generic, not the Eloquent builder, so later `allowed*` calls still resolve —
  forward, then re-wrap when the forwarded result is the builder itself.
- `QueryBuilder::for(Post::class)->getEloquentBuilder()` / `->getSubject()` — declared methods,
  typed from their signatures.
- Soft deletes (`withTrashed()`) forwarded as for the builder.

## Test plan

New `tests/Support/QueryBuilderModelTypeTest.php`; the stub gains `__construct($subject)`,
`__call` forwarding and `for(Builder|Relation|string $subject)`.

Inference-level (with `getStatementType()` / `analyzeFile()` from `tests/Pest.php`):

1. `QueryBuilder::for(SamplePostModel::class)` → `Generic<QueryBuilder, [SamplePostModel]>`.
2. `QueryBuilder::for(SamplePostModel::query())` → same.
3. `->allowedFilters('x')->get()` → collection of `SamplePostModel`.
4. `->paginate()` → `LengthAwarePaginator<int, SamplePostModel>`.

Document-level (with `generateForRoute()`):

5. A route returning `->get()->toResourceCollection()` → resource collection schema.
6. `->first()` → nullable model schema.
7. `allowedFields('id')` on `QueryBuilder::for(SamplePostModel::query())` → `fields[<table>]`.
8. A subject the inference cannot type (a table string) → no response change and no exception.
9. Every existing Query Builder test passes unchanged.

## Size

M — one class-definition extension, one infer extension with forwarding, a small change in the
parameter extension, ~9 tests.

## Risks

- Forwarding all magic calls can mis-type a method that `QueryBuilder` handles itself; restrict
  the "fluent" list to methods the class declares (read its definition) and forward the rest.
- A stub that diverges from the real package hides bugs; build the forwarding test against the
  real `spatie/laravel-query-builder` in a dev-only test once it is added to `require-dev`
  (a new dev dependency — owner decision).

## Dependencies

None. Spec 08 builds on the type introduced here.
