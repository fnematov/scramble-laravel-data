# 04 — Partials called on the returned Data

Status: not scheduled · Size: L · Package: `spatie/laravel-data` ^4

## Problem

laravel-data lets a controller shape one response with partials called on the object it returns:

```php
return CompanyData::from($company)
    ->include('contact')
    ->only('id', 'title', 'contact.email', 'jobs.{id,name}');
```

Scramble PRO documents the shape that call produces: `include`, `exclude`, `only`, `except`, their
`…When` (conditional) and `…Permanently` variants, nested dot paths, `{a,b}` field lists and `*`.
When the resulting shape equals the component it emits a `$ref`; when it differs it inlines the
schema. When the type only comes from a return type hint (no call to analyse), every lazy property
is documented as optional.

This package ignores those calls. The response is always the class component:

- `LaravelDataTypeToSchema::toSchema()` builds the schema from the class name only
  (`src/Support/TypeToSchemaExtensions/LaravelDataTypeToSchema.php:93–98`).
- Only the class-level `includeProperties()` affects `required`
  (`LaravelDataTypeToSchema.php:184`, `:205–212`, `defaultIncludes()` at `:249`).
- No infer extension handles the partial methods: `LaravelDataPaginatedInferExtension` covers
  `paginated`, `list`, `collect` and the response wrappers only
  (`src/Support/InferExtensions/LaravelDataPaginatedInferExtension.php:67–101`). The methods
  are declared `: static` (`spatie/laravel-data/src/Support/Partials/ForwardsToPartialsDefinition.php:19–146`),
  so the inferred type after `->include('contact')` is the bare `ObjectType(CompanyData)` and the
  partial information is lost.
- `tests/LaravelData/RequestPartialsTest.php` covers the `?include=` query parameters the client
  may send (`allowedRequestIncludes()`), not the partials the code applies.

Result: a property hidden by `only()` is documented as present, a default lazy property forced in
by `include()` is documented as optional (or, after spec 02, absent).

## Proposed behaviour

Input:

```php
class CompanyData extends Data
{
    public function __construct(
        public int $id,
        public string $title,
        public string $internalNote,
        public Lazy|ContactData $contact,          // default lazy
        /** @var Lazy|Collection<int, JobData> */
        public Lazy|Collection $jobs,
    ) {}
}

class CompanyController
{
    public function show(Company $company)
    {
        return CompanyData::from($company)
            ->include('contact', 'jobs')
            ->only('id', 'title', 'contact.email', 'jobs.{id,name}');
    }

    public function index()
    {
        return CompanyData::collect(Company::paginate())->except('internalNote');
    }

    public function plain(Company $company): CompanyData
    {
        return $this->resolve($company);   // not analysable → type hint
    }
}
```

Expected output:

```yaml
# GET /companies/{company} — differs from the component → inline
schema:
  type: object
  properties:
    id: { type: integer }
    title: { type: string }
    contact:
      type: object
      properties: { email: { type: string } }
      required: [email]
    jobs:
      type: array
      items:
        type: object
        properties: { id: { type: integer }, name: { type: string } }
        required: [id, name]
  required: [id, title, contact, jobs]

# GET /companies — items inline without internalNote; paginator envelope unchanged

# GET /companies/{company}/plain — $ref: '#/components/schemas/CompanyData'
#   every Lazy property optional (type-hint fallback)
```

Rules:

| Call | Effect on the documented shape |
|---|---|
| `include(p…)`, `includePermanently(p…)` | the lazy property at `p` is present and `required` |
| `exclude(p…)`, `excludePermanently(p…)` | the lazy property at `p` is absent |
| `only(p…)`, `onlyPermanently(p…)` | only the listed paths remain at their level |
| `except(p…)`, `exceptPermanently(p…)` | the listed paths are removed |
| `includeWhen` / `excludeWhen` / `onlyWhen` / `exceptWhen` with a literal `true` | as the unconditional call |
| the same with a literal `false` | no effect |
| the same with any other condition | the affected property becomes optional (present or not at runtime) |
| a path segment `{a,b}` | a field list at that level |
| a path segment `*` | all properties at that level |

The component (`$ref`) stays the class's default shape (after specs 02 and 03). A partial set that
produces the same schema keeps the `$ref`.

## Design

1. **A type that carries the partials.** Add `Support\LaravelData\DataPartialsType extends
   ObjectType` with four lists (`include`, `exclude`, `only`, `except`), each a list of
   `{path: string, conditional: bool}`. Because it extends `ObjectType` of the Data class,
   `LaravelDataTypeToSchema::shouldHandle()` (`:87–91`) still matches and every consumer that
   checks `isInstanceOf(Data::class)` keeps working.
2. **Infer extension.** `Support\InferExtensions\LaravelDataPartialsInferExtension implements
   MethodReturnTypeExtension`, `shouldHandle` = instance of `Data` or `DataCollection`/
   `PaginatedDataCollection`/`CursorPaginatedDataCollection` (they forward partials to items).
   For each of the twelve methods it reads the literal string arguments (`LiteralStringType`;
   a non-literal argument makes the call "unknown" → mark the whole result `unknownPartials` and
   fall back to the type-hint rule) and returns a new `DataPartialsType` with the entry appended.
   Condition literals come from `LiteralBooleanType`. Register it in the default infer list next
   to `LaravelDataPaginatedInferExtension` (`src/ScrambleServiceProvider.php:223`).
3. **Path parsing.** Reuse laravel-data's own parser: `Spatie\LaravelData\Support\Partials\Partial::create($path)`
   gives the segments (nested, field list, all). Do not write a second parser.
4. **Schema.** In `LaravelDataTypeToSchema`, when the type is a `DataPartialsType`, build the
   default schema as today, then apply the partials top-down, recursing into nested Data and
   collection items through the same builder with the remaining path segments. Compare the result
   with the component schema (serialised arrays); equal → `Reference`, different → inline.
   `toResponse()` (`:100–119`) keeps wrap and status logic unchanged.
5. **Collections.** `collect(...)->except(...)` on a `DataCollection` applies to the item schema;
   `LaravelDataCollectionTypeToSchema` and the paginated transformer pass the partials to the
   item build.
6. **Type-hint fallback.** When the response type comes from a return type hint or a `@return`
   tag (`RouteResponseTypeRetriever.php:150–160`) and not from analysed code, every lazy property
   is optional, matching PRO.

No configuration key: the behaviour follows the code. An escape hatch is the existing
`#[SchemaName]`/`@response` override.

## Edge cases

- A path to a non-lazy property in `include()` — laravel-data ignores it; so does the schema.
- `only('contact.email')` without `include('contact')` on a default lazy `contact` — laravel-data
  does not include it; the schema follows (absent).
- Mapped names (`#[MapOutputName]`): paths use the PHP property name in laravel-data; resolve them
  before applying the output mapping.
- Recursive Data: the partial walk follows the same guard as `buildSchemaFromDataClass()`
  (`:173–178`).
- Partials set inside the Data class (`fromModel()` calling `include`) are spec 02's
  `defaultIncluded`, not this spec.
- A response that varies per branch (`if … return A->only(..); return A;`) yields two types; the
  union is documented as `anyOf` like any other union response.

## Test plan

New `tests/LaravelData/ReturnPartialsTest.php`, fixtures in the file (`ReturnPartialsTest_*`):

1. `include()` of a default lazy property → present and required; schema inlined.
2. `exclude()` of a `defaultIncluded` property (after spec 02) → absent.
3. `only('id', 'title')` → exactly two properties.
4. `except('internalNote')` → all but one.
5. Nested `only('contact.email')` and field list `jobs.{id,name}` → nested object and item shapes.
6. `includeWhen('contact', $flag)` with a non-literal condition → `contact` present, not required.
7. `includeWhen('contact', true)` → required; `includeWhen('contact', false)` → unchanged `$ref`.
8. Partials whose result equals the component → `$ref` kept (assert no inline).
9. `collect(...)->except()` on a paginator → envelope unchanged, items inline without the field.
10. Return type hint only → `$ref`, every lazy property optional.
11. A non-literal argument (`->only(...$fields)`) → type-hint rule, no exception.
12. Snapshot one full document to catch accidental changes to unrelated routes.

Run the whole `tests/LaravelData` suite: no existing snapshot may change unless the route calls a
partial method.

## Size

L — a new type, an infer extension, a recursive schema transform, collection plumbing, ~12 tests.

## Risks

- Inline schemas grow the document and fragment client generators' types; mitigated by keeping
  `$ref` whenever the shape is unchanged.
- `DataPartialsType` must survive type merging (unions, `TypeHelper`) without degrading to a plain
  `ObjectType` in some paths — test a union response explicitly.
- Coupling to laravel-data's `Partial` internals (4.x only); pin via the existing `^4.0`.

## Dependencies

- Spec 02 (default vs conditional `Lazy`, `#[AutoLazy]`, `defaultIncluded`) — required: without it
  "present by default" is undefined.
- Spec 03 (`excludeProperties()`, `onlyProperties()`, `exceptProperties()`) — the class-level
  partials are the baseline this spec applies on top of.
