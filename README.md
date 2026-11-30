<p>
  <a href="https://scramble.dedoc.co" target="_blank">
    <img src="./.github/gh-img.png?v=1" alt="Scramble – Laravel API documentation generator"/>
  </a>
</p>

# Scramble for Laravel Data

A fork of [dedoc/scramble](https://github.com/dedoc/scramble) that teaches Scramble to understand
[spatie/laravel-data](https://github.com/spatie/laravel-data) `Data` classes.

Scramble generates OpenAPI 3.1.0 documentation for a Laravel application straight from your code, without
asking you to write PHPDoc annotations. Upstream Scramble infers types from plain PHP, Eloquent models and
API resources — but it does not know about `Spatie\LaravelData\Data`, so a `Data` class used as a request
payload or returned from a controller ends up documented as a bare object. This fork fills that gap.

> **Heads up:** this fork ships under the `Fnematov\ScrambleLaravelData\` namespace, not `Dedoc\Scramble\`.
> It registers the same `scramble` config file, views and `/docs/api` routes as upstream, so install one or
> the other — not both.

## Installation

```shell
composer require fnematov/scramble-laravel-data
```

The service provider is auto-discovered. After install you have two routes:

- `/docs/api` — UI viewer for your documentation
- `/docs/api.json` — the OpenAPI document describing your API

By default these are available only in the `local` environment. You can change that
[by defining the `viewApiDocs` gate](https://scramble.dedoc.co/usage/getting-started#docs-authorization).

## What this fork adds

### Data classes as request payloads

Type-hint a `Data` class on a controller action and its properties are documented as the request body — or
as query parameters for `GET` and `HEAD` routes. A `DELETE` route keeps a body, since Laravel reads it and a
field such as a password must not end up in the URL — for a `FormRequest` and an inline `validate()` call too.
Set `scramble.delete_body` to `query` to document a `DELETE` route's validated input as query parameters
instead.

The request gets its own component, named after the response one with a `Request` suffix
(`CreateUserDataRequest`), or after `#[SchemaName('...', input: '...')]`; nested `Data` in a request points to
request components too. Request keys are the names laravel-data reads (`#[MapInputName]`, `#[MapName]`,
class-level mappers, `data.name_mapping_strategy.input`), response keys the names it writes
(`#[MapOutputName]`, `data.name_mapping_strategy.output`).

```php
use Spatie\LaravelData\Attributes\Validation\{Email, Max};
use Spatie\LaravelData\Data;

class CreateUserData extends Data
{
    public function __construct(
        public string $name,
        #[Email]
        public string $email,
        #[Max(500)]
        public ?string $bio = null,
    ) {}
}
```

```php
public function store(CreateUserData $data): UserData
{
    // ...
}
```

A response schema marks **required** every key the `Data` always sends: a nullable or defaulted property is
required (and nullable), an `Optional` one is not, and a `Lazy` one is required only when the class includes
it by default (a plain name or `true` in `includeProperties()`). A `#[Hidden]` property is left out of the
response, a `#[Computed]` one is `readOnly` there and left out of the request. A request property is
required unless its type allows `null`, it is `Optional` or `Lazy`, or it declares a default value (a
promoted constructor default included, written to the schema as `default`). `Optional` and `Lazy` are
dropped from the union, so `string|Optional` is documented as a `string`.

A request schema follows the rules laravel-data validates with — the validation attributes, the rules it
infers from the types and `rules()`, merged the way laravel-data merges them — so `required`, `sometimes`,
`max:5` and the like reach the schema. When `rules()` cannot run without a real request, the schema falls
back to the property types and a warning diagnostic names the class. Only one schema is produced: Scramble's form-request path stands down for a
`Data` class. A `Data` that rebuilds its input in `prepareForPipeline()` reads request fields that are not its
properties, so its request schema is left untyped with a warning — document that body explicitly; its response
schema is typed as usual. A route taking a request `Data` documents the `422` laravel-data answers when
validation fails, as a `FormRequest` route does. A property filled from the route
(`#[FromRouteParameter]`, `#[FromRouteParameterProperty]`) is no request field and is left out of the request
schema; with `replaceWhenPresentInPayload: false` the body may still send it, so it is kept but optional.

An action that reads its input from the request instead of taking it as an argument declares it:

```php
#[RequestBody(ImportData::class, contentType: 'multipart/form-data')]   // one per content type
#[RequestBody(BulkData::class)]                                        // application/json
public function import(Request $request) { /* … */ }

#[QueryParametersFrom(ExportFilterData::class)]                        // one query parameter per input property
public function export(Request $request) { /* … */ }
```

A declared body replaces the one inferred from the action; a `Data` class is documented as its request component,
any other class as Scramble documents it. A query parameter the operation already has is kept.

Both attributes also go on a `Data` class — one that rebuilds its input from the body it is sent, say. Every action
taking that class as its argument documents the declared body or query parameters instead of the class's own schema,
unless the action declares its own. An extension building operations itself (several routes sharing one action)
calls `DeclaredRequestDataExtension::documentDeclaredOn($operation, InputData::class, $transformer)`, which
returns `false` when the class declares nothing.

### Validation attributes become schema constraints

Spatie validation attributes are translated into real OpenAPI keywords instead of being dropped:

| Attribute | OpenAPI output |
| --- | --- |
| `#[Email]` | `format: email` |
| `#[Url]` | `format: uri` |
| `#[Uuid]` / `#[Ulid]` | `format: uuid` / `format: ulid` |
| `#[IP]` | `anyOf` of `format: ipv4` and `format: ipv6` |
| `#[IPv4]` | `format: ipv4` |
| `#[IPv6]` | `format: ipv6` |
| `#[DateFormat('Y-m-d')]` | `format: date` |
| `#[DateFormat('Y-m-d H:i:s')]` | `format: date-time` |
| `#[Min]`, `#[Max]`, `#[Size]`, `#[Between]` | `minLength`/`maxLength`, `minimum`/`maximum` or `minItems`/`maxItems`, picked from the property type |
| `#[Regex]` | `pattern`, with the PHP delimiters stripped (see below) |
| `#[Nullable]` | nullable type |

A PHP regex — from `#[Regex]` or a `regex:` rule, any delimiter — becomes an ECMA-262 `pattern`. What it cannot
carry is reported as a warning naming the field: a modifier other than `u` (`/i`, `/x`, `/m`, …) is dropped
from the pattern, and a pattern using a PCRE-only construct (lookbehind, an atomic group, a conditional, an
inline modifier such as `(?i)`, a backtracking verb) is left out.

### Responses

A `Data` returned from a `POST` route is documented as `201 Created`, as laravel-data answers, unless the class
overrides `calculateResponseStatus()`. A top-level response is wrapped under the class's `defaultWrap()` key, or
`config('data.wrap')`; nested `Data` is never wrapped.

Another status is declared with `#[ResponseStatus(202)]` on the `Data` class (every route returning it) or on the
controller method (that route; the method wins). When the status depends on your own runtime rule, register a
`ResponseStatusResolver` in `scramble.laravel_data.status_resolver`: it gets the class, the route and the status
found so far, and returns another one or `null` to keep it.

```php
class QueuedStatuses implements \Fnematov\ScrambleLaravelData\Contracts\ResponseStatusResolver
{
    public function resolve(string $dataClass, RouteInfo $routeInfo, int $status): ?int
    {
        return method_exists($dataClass, 'responseStatus') ? $dataClass::responseStatus() : null;
    }
}
```

A response `Data` (or a collection of it) that allows request partials documents them as query parameters:
`include`, `exclude`, `only` and `except`, each a comma-separated list, present only when
`allowedRequestIncludes()` & co. allow it, with the allowed names as an `enum` (no `enum` when the method
returns `null` or `'*'`). A lazy property is documented as always sent (required) when it is listed in
`includeProperties()`, or when every `new self(...)` / `new static(...)` in the Data's own factories passes it
`Lazy::…()->defaultIncluded()` (or a plain value); `Lazy::when()`, a lazy without `defaultIncluded()`, or a
`defaultIncluded($condition)` leaves it optional. Under `#[AutoLazy]` (property or class) a plain value is a
default lazy, under `#[AutoWhenLoadedLazy]` a conditional one. A Data built only outside its own class is read
from `includeProperties()` and these attributes alone. A default lazy — `Lazy::create()` / `closure()` /
`inertia()`, `#[AutoLazy]` — is sent only when included: with `scramble.laravel_data.default_lazy` set to
`hidden` it is left out of the response schema unless a factory includes it by default or
`allowedRequestIncludes()` lets the client include it; a conditional lazy (`when()`, `whenLoaded()`) always
stays, optional. The other permanent partials apply to the response schema too:
`exceptProperties()` removes properties, `onlyProperties()` keeps only those it names, and
`excludeProperties()` keeps a lazy property optional even when it is included by default. Plain names are read
(a closure entry is decided at runtime); a dotted path targets a nested Data and is not applied.

OpenAPI keys an operation's responses by status, so two responses with one status (two errors that both answer
`409`, say) are merged into one instead of the last silently replacing the first: the descriptions joined with
"or", each media type's schemas as `oneOf` (a schema they share listed once), the headers and links of both,
and the merged response components listed under `x-merged-responses`. Responses with the same content stay one.

`Data::collect()` is documented from its arguments: into `DataCollection` or from an array, an array of items;
into `PaginatedDataCollection` or `CursorPaginatedDataCollection`, laravel-data's
`{data, links, meta}` envelope; from a Laravel paginator, the paginator itself.

### List and paginated responses (fork helpers, deprecated)

> **Deprecated.** These helpers answer a camelCase envelope laravel-data does not know. Return
> `Data::collect($paginator, PaginatedDataCollection::class)` (laravel-data's `{data, links, meta}`, documented
> above) or declare your own envelope (next section). The helpers keep working until the next major.

Add the `HasPaginatedResponse` trait to a `Data` class to return documented collection responses:

```php
use Fnematov\ScrambleLaravelData\Support\LaravelData\HasPaginatedResponse;
use Spatie\LaravelData\Data;

class UserData extends Data
{
    use HasPaginatedResponse;

    public function __construct(
        public int $id,
        public string $name,
    ) {}
}
```

```php
public function index()
{
    return UserData::paginated(User::query()->paginate());
}

public function all()
{
    return UserData::list(User::all());
}
```

`paginated()` documents and returns:

```json
{
  "items": [{ "id": 1, "name": "Ada" }],
  "totalCount": 42,
  "totalPages": 3,
  "currentPage": 1,
  "perPage": 15,
  "hasMorePages": true
}
```

`list()` documents and returns `{ "items": [...] }`. The item schema is a `$ref` to the `Data` class, so it
is not inlined at every call site.

### Your own list envelope

An application that answers lists through its own class (`ListResponse::of(UserData::class, $paginator)`)
declares its shape once and every endpoint returning it is documented with typed items:

```php
// config/scramble.php
'laravel_data' => [
    'list_envelopes' => [
        \App\Http\ListResponse::class => [
            'factory' => 'of',        // the static method naming the item class
            'data_arg' => 0,          // the position of that class-string argument
            'items_key' => 'data',
            'meta_key' => 'meta',     // null: no meta object
            'meta' => [
                'current_page' => 'int',
                'total' => 'int',
                'next_cursor' => '?string',   // ? makes a value nullable, [] a list
                'totals' => '?template:1',    // the second template type, from @return ListResponse<UserData, TotalsData>
            ],
        ],
    ],
],
```

The item class comes from the factory call or a `@return ListResponse<UserData>` annotation; a
`template:N` meta value the type does not carry is left out.

### Property types Scramble now resolves

- **Backed enums** — a `$ref` to the enum component, including arrays of enums (`Status[]`); any class that is
  not `Data` goes through Scramble's type transformer, so your own type-to-schema extensions apply inside
  `Data` too
- **Unit (backing-less) enums** — laravel-data sends and reads only backed enums by itself, so a unit enum is a
  `string` enum of its case names only when a transformer (response) or cast (request) is declared for it, on
  the property (`#[WithTransformer]`, `#[WithCast]`) or in `data.transformers` / `data.casts`; otherwise it is
  documented as any value (`{}`) with a warning, or stops the export in strict mode — never as an `object`
- **`UploadedFile`** and `UploadedFile[]` — `string` with `format: binary` and
  `contentMediaType: application/octet-stream`
- **Collections** — item types read the way laravel-data reads them: `#[DataCollectionOf(T::class)]`,
  `list<T>`, `T[]`, `array<int, T>`, `Collection<int, T>` and `Collection<T>`
- **Self-referencing `Data` classes** — emitted as a `$ref` rather than nesting forever
- **Maps keyed by text** — `array<string, T>` becomes `{type: object, additionalProperties: T}`; set
  `scramble.laravel_data.text_keyed_maps` to `fail` to refuse them (an empty map serialises as `[]`)
- **Docblock array types** — the property's `@var` or the constructor's `@param` on an `array`, `iterable` or
  `Collection` property is read as phpdoc AST, class names resolved against the file's imports (aliases and
  group `use` included): shapes `array{…}` with optional keys (`key?:`) left out of `required`, nested shapes,
  `list<…>`, `array<K, V>`, `T[]` and unions at any depth
- **Dates** — any `DateTimeInterface` (the interface itself included) is a `string`, `format: date` when the
  format laravel-data writes (`#[WithTransformer(DateTimeInterfaceTransformer::class, format: …)]`, else
  `data.date_format`) has no time part, `date-time` otherwise; a request reads `#[WithCast]`'s format instead
- **`mixed`** — any value (`{}`); **scalar unions** such as `int|string|null` — `anyOf`, collapsed to a type
  list when every member is a plain type; **`true` / `false`** — a `boolean` with that `const`
- **Polymorphic `Data`** — an abstract `Data` implementing `PropertyMorphableData` is `oneOf` the classes
  `morph()` resolves, with a `discriminator` on its `#[PropertyForMorph]` property. The values are the enum
  cases when that property is a backed enum, otherwise the string literals in `morph()`; each is kept only
  when calling `morph()` with it returns a subclass (request schemas map to the `…Request` components)
- **Docblocks** — the class summary describes the schema; a property's summary (else its `@var` or the
  constructor's `@param` description) describes the property, `@example` lines become `examples` (JSON
  when they parse as JSON, text otherwise) and `@deprecated` marks it deprecated. One tag per line, as
  phpdoc reads them
- **Examples** — every response `Data` component gets an `examples` value built from its properties: the
  property's `@example`, else its default, the first enum case, a nested component's own example, a sample
  for the format (`date-time`, `email`, `uuid`, …) or a placeholder of the type; a key that cannot be sampled
  truthfully (a `pattern`, a binary string, `mixed`, a self-reference) is left out. Set
  `scramble.laravel_data.examples` to `false` to turn it off. The property values themselves come from the
  [example providers](#example-providers), so the component example carries the same realistic values
- **Strict mode** — with `scramble.laravel_data.unresolved_types` set to `fail`, a property the export
  cannot type — a list whose element type is written nowhere included — stops the export with its class and
  name instead of being documented untyped

### Spatie Query Builder parameters

A route whose action builds `QueryBuilder::for(...)` (spatie/laravel-query-builder) documents what it allows,
read from the action's source — the package itself is not required:

- `allowedFilters()` — one `filter[name]` parameter per filter, described by its kind (partial, `exact`,
  `scope`, …)
- `allowedSorts()` — `sort`, a comma-separated list whose `enum` holds each field and its `-` descending form
- `allowedIncludes()` — `include`; `allowedFields()` — one `fields[resource]` per resource, the model's own
  table for unprefixed fields

Names given as string literals, arrays of them or `AllowedFilter::exact('id')`-style factories are read;
anything computed is skipped. Renamed parameters in `config('query-builder.parameters')` are followed.

Query Builder rejects a filter, sort, include or field the action does not allow with `400 Bad Request`
(`InvalidFilterQuery` and its siblings), so such a route documents that `400` — the response Scramble, or your
`scramble.errors` classifier, gives the exception.

### Docs viewers, self-hosted

All three viewers — Elements (`'renderer' => 'elements'`, the default), Scalar (`'scalar'`) and Fabric
(`'fabric'`) — load a pinned copy shipped with this package, with its SRI hash, so the docs page needs no
third-party host:

| Viewer | Bundled | License | Directory |
|---|---|---|---|
| Stoplight Elements | `@stoplight/elements` 8.4.2 (`web-components.min.js`, `styles.min.css`) | Apache-2.0 | `resources/dist/elements/` |
| Scalar | `@scalar/api-reference` 1.78.1 (`dist/browser/standalone.js`) | MIT | `resources/dist/scalar/` |
| Fabric | upstream's preview build | — | `resources/dist/fabric/` |

Each directory holds a `manifest.json` (version, npm tarball and its sha512, every file's SHA-256 and
SRI hash) and the viewer's license files. `php bin/docs-assets.php fetch` re-vendors Elements and Scalar
from the npm registry, refusing a tarball whose sha512 is not the pinned one; `php bin/docs-assets.php verify`
checks every file against its manifest.

Publish the files once, and again after every update:

```shell
php artisan vendor:publish --tag=scramble-assets --force
```

or let Composer do it:

```json
"scripts": {
    "post-update-cmd": [
        "@php artisan vendor:publish --tag=scramble-assets --force"
    ]
}
```

`scramble-elements-assets`, `scramble-scalar-assets` and `scramble-fabric-assets` publish one viewer each.
The files land in `public/vendor/scramble/<viewer>/`; each name carries the first eight hex digits of its
SHA-256, so a new build never hits a stale browser cache. Until they are published the docs page says so.

Set `scramble.ui.assets.<viewer>.source` to `cdn` to load the same pinned files from unpkg (Elements) or
jsdelivr (Scalar) with the same SRI hash; for Fabric, `cdn` loads upstream's unversioned preview build.

Scalar is configured to stay on your host: no `proxyUrl` (its "Try it" requests go straight from the
browser, not through `proxy.scalar.com`), `telemetry` off, `withDefaultFonts` off (no `fonts.scalar.com`),
the agent and MCP features disabled. A config published before this release still carries
`'proxyUrl' => 'https://proxy.scalar.com'` and `'cdn' => …` under `renderers.scalar` — remove both; `cdn` is
no longer read, `ui.assets.scalar.script` replaces the file instead.

### Docs page under a Content-Security-Policy

The docs views load their files with subresource integrity and put a nonce on every `<script>`, `<style>`
and stylesheet `<link>`:

```php
// config/scramble.php
'ui' => [
    // a literal, or a callable / invokable class receiving the request
    'csp_nonce' => [\App\Http\Middleware\ContentSecurityPolicy::class, 'nonce'],

    // replace a viewer's file; a key left out keeps the bundled copy
    'assets' => [
        'elements' => [
            'script' => ['url' => '/js/elements.js', 'integrity' => 'sha384-…'],
        ],
    ],
],
```

A callable array or a class name keeps the config cacheable (`php artisan config:cache`), a closure does not.

The smallest policy each viewer renders under with the bundled files (checked in headless Chrome, every
request same-origin; `connect-src 'self'` is what "Try it" needs for an API on the same host):

| Viewer | Content-Security-Policy |
|---|---|
| Elements | `default-src 'none'; script-src 'nonce-…'; style-src 'self' 'unsafe-inline'; connect-src 'self'` |
| Scalar | `default-src 'none'; script-src 'nonce-…'; style-src 'unsafe-inline'; connect-src 'self'` |
| Fabric | `default-src 'none'; script-src 'nonce-…' 'wasm-unsafe-eval'; style-src 'unsafe-inline'; connect-src 'self'` |

- `style-src 'unsafe-inline'`: all three inject styles at runtime. Keep the nonce out of `style-src`: a
  nonce there disables `'unsafe-inline'`.
- Elements loads its stylesheet from your host, hence `'self'` in `style-src`.
- Fabric compiles WebAssembly, hence `'wasm-unsafe-eval'` (not `'unsafe-eval'`).
- Scalar needs no `'unsafe-eval'`: its schema library probes `Function('')` once and falls back, which a
  `report-uri` records as one `script-src` violation per page load.
- Add `img-src` for a logo or images in your descriptions, and `connect-src` for an API on another host.

### Endpoint relations

Each operation can say where its request fields come from, which operations read its response and what a
client usually calls next:

```php
use Fnematov\ScrambleLaravelData\Attributes\{Before, InputFrom, Next, Source, UserInput};

#[UserInput('note')]
#[InputFrom('manager_id', 'staff.index', note: 'From the staff picker.')]
#[Next('orders.approve', why: 'Send it for approval.', parameters: ['order' => '$response.body#/data/id'])]
#[Before('companies.index')]
public function store(OrderData $data): OrderData { /* ... */ }

class OrderData extends Data
{
    public function __construct(
        #[Source('companies.index', 'data[].id')]
        public int $company_id,
    ) {}
}
```

A relation names its target by route name, operationId or `METHOD /uri`. The export writes them as:

- `x-relations` on the operation — `input_from`, `used_by` (computed as the reverse of every `input_from`),
  `next` and `before`;
- `x-source` on the parameter or request body field an `input_from` names — a list of
  `{operationId, path}`; a field of a shared component lists the sources of every operation that uses it;
- an OpenAPI **link** on the first 2xx response for every `next`, with its `parameters`;
- a Markdown **Input from / Used by / Next / Before** section in the description, linking operations by their
  anchor in the viewer `scramble.renderer` names — the router path `/operations/<operationId>` for Stoplight
  Elements (and any renderer it does not know; a `#/…` link would be appended to Elements' current hash), `#operations/<operationId>` for Fabric (the Fabric relations panel uses the same),
  Scalar's navigation id `#tag/<tag slug>/<METHOD><path>` (`#<METHOD><path>` for an untagged operation) for
  Scalar — for viewers that render neither (`scramble.relations.markdown`).

The Fabric viewer adds a **Relations** panel that follows the operation currently open: its `x-relations` and the
links of its responses, each related operation a link that opens it. On the overview, or on an operation without
relations, the panel is hidden.

`php artisan scramble:export --arazzo=api.arazzo.json` also writes the declared flows as an
[Arazzo 1.0](https://spec.openapis.org/arazzo/latest.html) document over the exported OpenAPI file: every
chain of declared `#[Next]` relations from an operation no declared `next` leads to is a workflow, one step per
operation, a `next` parameter taken from a runtime expression (`$response.body#/data/id`) being an output of the
step before and the value of the next step's parameter. Inferred flows are left out.

Without any declaration the export also **infers** relations, marked `inferred: true` and never overriding a
declared one (`scramble.relations.infer`, on by default):

- a request field's source — the table of its `exists` rule, a route parameter (`{company}`, with the bound
  model's route key), or an `*_id` / `*_ids` name — is the list operation of that resource
  (`GET …/companies`), at `data[].id` or `[].id` depending on its response;
- creating (`POST …/companies`), updating (`PUT|PATCH …/companies/{company}`) or listing a resource leads
  to its show operation, linked through the created id, the path parameter or the first listed id.

The Fabric viewer also shows a **Relations** panel (bottom right) listing each operation's relations with
links to them; it appears only when the document has relations and carries the CSP nonce. Elements shows the
Markdown section.

Relations kept outside the controllers come from `RelationProvider` classes listed in
`scramble.relations.providers`. A relation naming an undocumented route is a warning, or fails the export
with `scramble.relations.strict`. So is a declared `#[InputFrom]` / `#[UserInput]` / `#[Source]` whose field is
not a parameter or body field of the operation (`lines[].product_id` steps into array items), or whose source path
(`data[].id`) is not in the source operation's 2xx response. A schema the document cannot see into is not flagged.

## Extension points

### Error responses in your own shape

When your exception renderer answers every error with one envelope and a code, document it the same way:

```php
// config/scramble.php
'errors' => [
    'classifier' => \App\OpenApi\ErrorClassifier::class,   // implements Contracts\ErrorClassifier
    'envelope' => \App\Http\ErrorEnvelopeData::class,       // a Data class, or a Contracts\ErrorEnvelope
    'unclassified' => 'default',                             // or 'omit'
],
```

```php
final class ErrorClassifier implements \Fnematov\ScrambleLaravelData\Contracts\ErrorClassifier
{
    public function classify(ObjectType $exception): ?ErrorClassification
    {
        return match (true) {
            $exception->isInstanceOf(AuthorizationException::class) => new ErrorClassification(403, 'forbidden'),
            $exception->isInstanceOf(ValidationException::class) => new ErrorClassification(422, 'validation_failed'),
            default => null,
        };
    }
}
```

Each classified error becomes `components.responses.<code>` and every operation that can throw it references
that component. An exception the classifier returns `null` for keeps Scramble's own response, or with
`'unclassified' => 'omit'` is left out. An extension adding responses of its own uses
`$operation->addResponseOnce($response)`, which skips a response the operation already has.

### Middleware describers

A middleware that reads a header or can answer on its own (an idempotency guard, a lock, a stage gate) is
described once and applies to every route it runs on — set on the route, the controller or a group:

```php
// config/scramble.php
'middleware_describers' => [
    \App\Http\Middleware\Idempotency::class => \App\OpenApi\IdempotencyDescriber::class,
    'locked' => \App\OpenApi\LockedDescriber::class,   // an alias works too
],
```

```php
final class LockedDescriber implements \Fnematov\ScrambleLaravelData\Contracts\MiddlewareDescriber
{
    public function describe(Operation $operation, RouteInfo $routeInfo, array $parameters): void
    {
        // `locked:3,minutes` → ['3', 'minutes']
        $operation->addResponseOnce(Response::json(423, 'Locked', new StringType));
    }
}
```

The package ships one describer, registered by default: `ThrottleRequests` → `ThrottleRequestsDescriber`. Every
throttled route — the throttle set on the route, the controller or a middleware group such as `api` — gets the 429
Scramble (or your `errors` classifier) documents for `ThrottleRequestsException`, with a required integer
`Retry-After` header. Keep the entry when you publish the config with your own describers. A route whose 429 is
not that error — a public endpoint the framework answers itself, outside your error envelope — opts out with
`#[IgnoreResponse(429)]` on its action, or with a route name or URI pattern in `scramble.throttle.except`
(`['keys.*', '.well-known/*']`); declare its real 429 with `#[Response(429, …)]` if you want it documented.

### Argument describers

The same for a controller argument of a class — an `ExpectedVersion` that reads `If-Match`, a list
definition that reads `filter[…]` and `sort`:

```php
'argument_describers' => [
    \App\Http\ExpectedVersion::class => \App\OpenApi\ExpectedVersionDescriber::class,
],
```

The describer (`Contracts\ArgumentDescriber`) gets the operation, the route and the `ReflectionParameter`;
an argument whose class extends the key matches too.

A describer is built through the container and can ask for the `TypeTransformer`, the `GeneratorConfig` or
`Infer` in its constructor.

### Example providers

Every schema node without an example — a component property, a parameter, a request body field, a response
field — gets one from the providers in `scramble.examples.providers`, asked in order. The first non-null
value that **satisfies the node's own schema** (type, format, enum, pattern, length, range) wins; a value that
does not is dropped and the next provider is asked, so a wrong guess never ships. A `$ref` never gets a
sibling example and no component is renamed: the providers run on the finished document.

```php
'examples' => [
    'providers' => [
        \App\OpenApi\DomainExampleProvider::class,                                   // yours first
        \Fnematov\ScrambleLaravelData\Support\Examples\GenericExampleProvider::class, // the default
    ],
],
```

```php
use Fnematov\ScrambleLaravelData\Contracts\ExampleProvider;
use Fnematov\ScrambleLaravelData\Support\Examples\ExampleContext;

final class DomainExampleProvider implements ExampleProvider
{
    public function example(ExampleContext $context): mixed
    {
        return match ($context->name) {
            'inn' => '123456789',
            'legal_name' => 'Acme LLC',
            default => null, // the next provider decides
        };
    }
}
```

`ExampleContext` carries the node's `name`, its dotted `path` (`items.*.sku`, the shape of a validation key;
a parameter's path is its name, `filter[status]`), the `location` (`component`, `body`, `response`, `query`,
`path`, `header`, `cookie`), the owning `class` of a component and the `component` name it is published under
(a Data request component `TariffDataRequest` → `class` `App\Data\TariffData`, so a role's `name` and a
company's `name` can be told apart; both null outside a component), the field's validation `rules` when the node
was built from them (`rule('digits')` → `['9']`) and the OpenAPI `schema` itself, with `type()`, `format()`,
`enum()`, `pattern()`, `nullable()`, `minimum()`/`maximum()`, `minLength()`/`maxLength()` and
`minItems()`/`maxItems()`.

The built-in `GenericExampleProvider` is deterministic (no randomness, no Faker): the first enum case; a
value per format (`email`, `uri`, `uuid`, `date`, `date-time`, `ipv4`, `ipv6`, …); a value read from the name
(`id` and `*_id` → a small positive integer, `email`, `phone`, `url`, `*_at` → a date-time, `*_date` → a date,
`page`/`per_page`, `lat`/`lng`, …) or a `digits:N` rule (an N-digit string); booleans `true`; otherwise a
short phrase from the name, fitted to the length bounds. It leaves alone a node with a default, a const or a
`pattern`. An empty `providers` list adds no examples.

### Global parameters and response headers

A header every endpoint reads (`Accept-Language`) or every response carries (`X-Request-Id`) is declared
once; referenced response components get the header too:

```php
'global_parameters' => [
    ['name' => 'Accept-Language', 'in' => 'header', 'description' => '…', 'schema' => ['type' => 'string', 'enum' => ['en', 'fr']]],
],
'global_response_headers' => [
    'X-Request-Id' => ['description' => 'Correlation id.', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'uuid']],
],
```

A schema takes `type`, `format`, `enum`, `default`, `nullable` and `items`.

### Breaking-change diff

`php artisan scramble:diff base.json current.json` lists what the current export lost against a baseline, one line
each, and exits 1 when anything was removed:

- `removed <path>` — a route, method, field, enum value, parameter or response the baseline had; a response field
  that is no longer `required`, a response header no longer required. A request field made optional loosens the
  contract and is not listed. Reworded `description`/`summary` and changed examples are prose, never a path.
- `changed <path>: <old> → <new>` — a `type` or `format` that changed: a warning, exit stays 0.
- `agreed …` / `unmatched …` — with `--agreed=removals.txt`, lines `<path> | <ticket> | <reason>` waive the removal
  they name (a route or a component, or anything beneath). Pass the same file from the baseline's commit as
  `--agreed-base=`: a line already there is the record of an earlier removal and waives nothing now.

`scramble.diff.append_only_paths` lists paths no agreed line may name (`components.schemas.ErrorCode`). Exit 2 when
a document is not a JSON object or an agreed line cannot be honoured.

An operation's response that is a `$ref` to `components.responses.<name>` is read as that component's body in both
documents: a referenced response and the inline one that replaces it when a second response joins its status
compare by content, headers and extensions, so a code dropped from an `x-error-codes` list is a removal and a
reference turned inline is not. `scramble.diff.prose_extensions` names `x-*` keys read as prose (endpoint
documentation), and `scramble.diff.ticket_pattern` is what an agreed line's ticket must match
(`'/^[A-Z][A-Z0-9]*-\d+$/'` for a Jira key; any non-blank word by default).

### Relative server URLs

With `'servers_relative' => true` a server given without a scheme and host, the default one built from
`api_path` included, is written as a path (`/api/v1`) instead of an absolute URL from `APP_URL`, so one exported
document works on every host it is served from. A server with a scheme stays as configured.

### Typed schema builders

The generator's fluent builders declare what they return, and two shortcuts build the common shapes:

```php
ObjectType::make(['id' => new IntegerType, 'name' => new StringType], required: ['id']);
Response::json(422, 'Validation failed', $envelope);
```

## Documentation

Everything not listed above behaves exactly like upstream Scramble, whose full documentation lives at
[scramble.dedoc.co](https://scramble.dedoc.co).

## Credits

Scramble is built by [Roman Lytvynenko](https://github.com/romalytvynenko) and the
[dedoc](https://github.com/dedoc) team. This fork only adds the `spatie/laravel-data` layer on top; all
credit for the documentation generator itself belongs upstream.

## License

MIT. See [LICENSE.md](LICENSE.md).
