# 07 — Query Builder: filter docs, default sort, count/exists includes

Status: not scheduled · Size: S–M · Package: `spatie/laravel-query-builder` (optional, not required)

## Problem

Scramble PRO documents three details of a `QueryBuilder` chain that this package drops:

1. **Filter documentation from PHPDoc.** A comment above an allowed filter becomes the parameter
   description; `@example`, `@var` and `@format` set the example, type and format.
2. **Default sort.** `defaultSort()` / `defaultSorts()` becomes the `default` of `sort`.
3. **Include variants.** A string include enables the relation, its count and its existence
   (`jobs`, `jobsCount`, `jobsExists`); `AllowedInclude::relationship()` enables only the relation
   since Query Builder 7.0.

Today, in `src/Support/OperationExtensions/QueryBuilderParametersExtension.php`:

- `names()` (`:79–104`) keeps only the literal name and the `AllowedFilter`/`AllowedSort` factory
  name; the node's `parsedPhpDoc` attribute is never read.
- `filters()` (`:110–125`) writes a fixed description per factory and always `{type: string}`.
- The collected methods are `allowedFilters`, `allowedSorts`, `allowedIncludes`, `allowedFields`
  only (`:49`); `defaultSort`/`defaultSorts` are not collected.
- `include` lists exactly the names given (`:64`); no `…Count`/`…Exists` values.
- The package still registers `QueryBuilderUsageNudgeExtension` (`src/ScrambleServiceProvider.php:370–381`,
  `src/Support/ProNudge/Extensions/QueryBuilderUsageNudgeExtension.php`), which tells the user to
  buy PRO for a feature this package implements.

## Proposed behaviour

Input:

```php
$companies = QueryBuilder::for(Company::class)
    ->allowedFilters(
        /**
         * The name to filter a company by. Several values: `Nike,Tesla`.
         * @example Tesla
         */
        'name',
        /** @format date */
        AllowedFilter::exact('created_at'),
        /** @var int */
        AllowedFilter::exact('employees'),
        AllowedFilter::trashed(),
    )
    ->allowedSorts('name', 'created_at')
    ->defaultSort('-name')
    ->allowedIncludes('jobs', AllowedInclude::count('employees_count'), AllowedInclude::relationship('people'))
    ->paginate();
```

Expected parameters (Query Builder 7.x):

```yaml
- name: filter[name]
  in: query
  description: "The name to filter a company by. Several values: `Nike,Tesla`."
  schema: { type: string }
  example: Tesla
- name: filter[created_at]
  in: query
  description: Exact match on `created_at`.
  schema: { type: string, format: date }
- name: filter[employees]
  in: query
  description: Exact match on `employees`.
  schema: { type: integer }
- name: filter[trashed]
  in: query
  description: "Include trashed records: `with` or `only`."
  schema: { type: string, enum: [with, only] }
- name: sort
  in: query
  schema:
    type: array
    items: { type: string, enum: [name, -name, created_at, -created_at] }
    default: [-name]
  style: form
  explode: false
- name: include
  in: query
  schema:
    type: array
    items: { type: string, enum: [jobs, jobsCount, jobsExists, employees_count, people] }
  style: form
  explode: false
```

Before Query Builder 7.0, `AllowedInclude::relationship('people')` also yields `peopleCount` and
`peopleExists`.

## Design

All changes stay in `QueryBuilderParametersExtension` (an `OperationExtension`); no new
extension point.

1. **Collect docs with names.** `names()` returns `{name, factory, doc}` where `doc` is the
   `parsedPhpDoc` of the argument (`Node\Arg`) or of the array item (`Node\Expr\ArrayItem`), the
   same attribute `RequestParametersBuilder` reads (`src/Support/IndexBuilders/RequestParametersBuilder.php:191–227`).
   Plain `//` comments fall back to `getComments()` as there.
2. **Apply docs to a filter.** Description: the doc summary + description, else today's factory
   text. `@example` → `example` via the existing `ExamplesExtractor`; `@var <type>` → schema from
   the PHPDoc type through the type transformer; `@format` → `format`. `@hidden` or `@ignoreParam`
   → skip the filter (same tags as request parameters).
3. **`trashed()`.** A `trashed` factory call without a literal first argument gets the name
   `trashed` and `enum: [with, only]` (Query Builder's default filter name; read it from the call
   when given).
4. **Default sort.** Collect `defaultSort` and `defaultSorts` arguments (string literals or
   `AllowedSort::…('name')` first arguments), keep the `-` prefix, and set the array schema's
   `default`. A default that is not among the allowed sorts is still documented (Query Builder
   accepts it).
5. **Include variants.** For a string include (and for `AllowedInclude::relationship()` before
   7.0) add `name.$countSuffix` and `name.$existsSuffix` using
   `config('query-builder.count_suffix', 'Count')` and `config('query-builder.exists_suffix', 'Exists')`.
   The installed major version comes from `Composer\InstalledVersions::getVersion('spatie/laravel-query-builder')`;
   unknown version → treat as ≥ 7. For a dotted include, document the nested prefixes that Query
   Builder allows and add count/exists only where its `AllowedInclude::fromString()` does —
   confirm the rule against the installed source while building; the test fixes the behaviour.
   `AllowedInclude::count()`/`exists()`/`custom()` keep their literal name.
6. **Drop the nudge.** Remove `QueryBuilderUsageNudgeExtension`, its stub tests' nudge
   assertions and `registerProNudge()`'s Query Builder entry; the method itself goes away if it
   registers nothing else.

## Edge cases

- Names built from variables or constants stay skipped (as today); a class constant
  (`self::FILTERS`) could be evaluated with the `ConstExprEvaluator` that `RulesNodes` uses — out of
  scope, note it for spec 08.
- `AllowedFilter::callback('x', fn …)` — no type is known; `@var` on it is the only way to type it.
- An `@example` on a sort or include is ignored (no per-value example in an enum).
- Renamed parameters (`query-builder.parameters.*`) keep working through `parameterName()` (`:191–196`).

## Test plan

Extend `tests/Support/QueryBuilderParametersTest.php`; extend the stubs in
`tests/Support/ProNudge/stubs/QueryBuilder.php` with `AllowedInclude`, `defaultSort`,
`defaultSorts` and `AllowedFilter::trashed()`.

1. A filter with a docblock summary and `@example` → description and example asserted.
2. `@format date` and `@var int` → `{type: string, format: date}` and `{type: integer}`.
3. A filter with `@hidden` → not documented.
4. `AllowedFilter::trashed()` → `filter[trashed]` with `enum: [with, only]`.
5. `defaultSort('-name')` and `defaultSorts('name', '-created_at')` → `default` asserted.
6. String include → three values; `AllowedInclude::count('employees_count')` → one value.
7. `AllowedInclude::relationship('people')` with the version helper faked to `6.x` → three
   values, faked to `7.x` → one value (put the version lookup behind a small resolver the test
   can swap).
8. Custom `count_suffix` config → suffix used.
9. The nudge is gone: generating a route that uses `QueryBuilder` adds no PRO nudge diagnostic.

## Size

S–M — one extension, ~9 tests, stub growth.

## Risks

- Changing default descriptions changes snapshots of users who already rely on them; only filters
  with a docblock change.
- The include rule differs between Query Builder majors; the version resolver must not fail when
  Composer metadata is missing (optimised autoloaders, PHARs) — fall back to ≥ 7.

## Dependencies

None. Pairs naturally with removing the PRO nudge (open item M7 of the fork review).
