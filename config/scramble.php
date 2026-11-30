<?php

use Fnematov\ScrambleLaravelData\Http\Middleware\RestrictedDocsAccess;

return [
    /*
     * Which routes to document. String or array form; use Scramble::routes() for custom selection.
     *
     * 'api_path' => [
     *     'include' => 'api',
     *     'exclude' => ['api/internal'],
     * ],
     *
     * Without *, patterns match path segments (api matches api and api/users, not apiary).
     * With *, Str::is is used (e.g. api/v*).
     *
     * One static include → default server is /{include} and paths are stripped (/users).
     * Multiple includes or wildcards → server defaults to / and paths stay full (/api/users).
     * Override with `servers`, or use Scramble::registerApi() for separate bases.
     */
    'api_path' => 'api',

    /*
     * Your API domain. By default, app domain is used. This is also a part of the default API routes
     * matcher, so when implementing your own, make sure you use this config if needed.
     */
    'api_domain' => null,

    /*
     * The path where your OpenAPI specification will be exported.
     */
    'export_path' => 'api.json',

    /*
     * Cache configuration for the generated OpenAPI document.
     *
     * Use `scramble:cache` to warm the cache and `scramble:clear` to invalidate it.
     */
    'cache' => [
        'key' => 'scramble.openapi',
        'store' => 'file',
    ],

    /*
     * OpenAPI version of the resulting document.
     */
    'openapi_version' => \Fnematov\ScrambleLaravelData\OpenApiVersion::V3_1,

    'info' => [
        /*
         * API version.
         */
        'version' => env('API_VERSION', '0.0.1'),

        /*
         * Description rendered on the home page of the API documentation (`/docs/api`).
         */
        'description' => '',
    ],

    'ui' => [
        'title' => null,

        /*
         * The nonce of the docs pages' inline scripts, for a Content-Security-Policy with `'nonce-…'`.
         * A literal, or a callable / invokable class receiving the request:
         * `[\App\Http\Middleware\ContentSecurityPolicy::class, 'nonce']`.
         */
        'csp_nonce' => null,

        /*
         * The files each viewer loads. `local` (the default) serves the pinned copy shipped with the
         * package, published with `php artisan vendor:publish --tag=scramble-assets --force` and loaded
         * with its SRI hash, so the page needs no third-party host. `cdn` loads the same pinned files
         * from unpkg / jsdelivr (Fabric: upstream's unversioned preview build).
         *
         * `script` / `style` replace a file outright: `['url' => …, 'integrity' => 'sha384-…']`;
         * set `integrity` to null to load it without one.
         */
        'assets' => [
            'fabric' => [
                'source' => 'local',
            ],
            'elements' => [
                'source' => 'local',
                // 'script' => ['url' => '/js/elements.js', 'integrity' => 'sha384-…'],
                // 'style' => ['url' => '/css/elements.css', 'integrity' => 'sha384-…'],
            ],
            'scalar' => [
                'source' => 'local',
            ],
        ],
    ],

    /*
     * Load Scramble's development tools on documentation pages. An explicit
     * SCRAMBLE_DEV_TOOLS value takes precedence over APP_DEBUG.
     */
    'dev_tools' => [
        'enabled' => env('SCRAMBLE_DEV_TOOLS', env('APP_DEBUG', false)),
    ],

    'renderer' => 'elements',

    'renderers' => [
        /*
         * Stoplight Elements config options: https://docs.stoplight.io/docs/elements/b074dc47b2826-elements-configuration-options
         */
        'elements' => [
            'view' => 'scramble::docs',
            'theme' => 'light',
            'hideTryIt' => false,
            'hideSchemas' => false,
            'logo' => '',
            'tryItCredentialsPolicy' => 'include',
            'layout' => 'responsive',
            'router' => 'hash',
        ],
        /*
         * Scalar API reference config options: https://scalar.com/products/api-references/configuration
         * No `proxyUrl`: "Try it" calls go straight from the browser instead of through proxy.scalar.com.
         */
        'scalar' => [
            'view' => 'scramble::scalar',
            'theme' => 'laravel',
            'darkMode' => false,
            'showDeveloperTools' => 'never',
            'agent' => ['disabled' => true],
            'mcp' => ['disabled' => true],
            'telemetry' => false,
            'withDefaultFonts' => false,
            'credentials' => 'include',
        ],
        'fabric' => [
            'view' => 'scramble::fabric',
        ],
    ],

    /*
     * The list of servers of the API. By default, when `null`, server URL will be created from
     * `scramble.api_path` and `scramble.api_domain` config variables. When providing an array, you
     * will need to specify the local server URL manually (if needed).
     *
     * Example of non-default config (final URLs are generated using Laravel `url` helper):
     *
     * ```php
     * 'servers' => [
     *     'Live' => 'api',
     *     'Prod' => 'https://scramble.dedoc.co/api',
     * ],
     * ```
     */
    'servers' => null,

    /*
     * Write a server given without a scheme and host (the default `api_path` one included) as a path relative
     * to the document's own host (`/api`), instead of an absolute URL built from `APP_URL`. Useful when one
     * exported document serves several hosts.
     */
    'servers_relative' => false,

    /**
     * Determines how Scramble stores the descriptions of enum cases.
     * Available options:
     * - 'description' – Case descriptions are stored as the enum schema's description using table formatting.
     * - 'extension' – Case descriptions are stored in the `x-enumDescriptions` enum schema extension.
     *
     *    @see https://redocly.com/docs-legacy/api-reference-docs/specification-extensions/x-enum-descriptions
     * - false - Case descriptions are ignored.
     */
    'enum_cases_description_strategy' => 'description',

    /**
     * Determines how Scramble stores the names of enum cases.
     * Available options:
     * - 'names' – Case names are stored in the `x-enumNames` enum schema extension.
     * - 'varnames' - Case names are stored in the `x-enum-varnames` enum schema extension.
     * - false - Case names are not stored.
     */
    'enum_cases_names_strategy' => false,

    /**
     * Whether to generate descriptions for enum cases that have no PHPDoc comment from name.
     * Available options:
     * - 'title' - Case names are converted to Title Case, e.g. `PendingReview`, `pendingReview` and
     *   `pending_review` all become "Pending Review".
     * - 'sentence' - Case names are converted to sentence case, e.g. `PendingReview`, `pendingReview` and
     *   `pending_review` all become "Pending review".
     * - 'as_is' - Cases names are documented as description as is.
     * - false - Case names are not stored as description.
     *
     * Where the descriptions are stored is controlled by `enum_cases_description_strategy`.
     */
    'enum_cases_auto_description_strategy' => false,

    /**
     * When Scramble encounters deep objects in query parameters, it flattens the parameters so the generated
     * OpenAPI document correctly describes the API. Flattening deep query parameters is relevant until
     * OpenAPI 3.2 is released and query string structure can be described properly.
     *
     * For example, this nested validation rule describes the object with `bar` property:
     * `['foo.bar' => ['required', 'int']]`.
     *
     * When `flatten_deep_query_parameters` is `true`, Scramble will document the parameter like so:
     * `{"name":"foo[bar]", "schema":{"type":"int"}, "required":true}`.
     *
     * When `flatten_deep_query_parameters` is `false`, Scramble will document the parameter like so:
     *  `{"name":"foo", "schema": {"type":"object", "properties":{"bar":{"type": "int"}}, "required": ["bar"]}, "required":true}`.
     */
    'flatten_deep_query_parameters' => true,

    /*
     * Where the validated input of a DELETE route (a Data class, a FormRequest, an inline `validate()` call) is
     * documented: `body` — Laravel reads a DELETE body, and a field such as a password must stay out of the
     * URL — or `query`.
     */
    'delete_body' => 'body',

    /*
     * Describers for what a middleware adds to every route it runs on (route, controller and group
     * middleware alike), keyed by the middleware's class or alias; each implements
     * \Fnematov\ScrambleLaravelData\Contracts\MiddlewareDescriber and gets the middleware's parameters.
     *
     * \App\Http\Middleware\Idempotency::class => \App\OpenApi\IdempotencyDescriber::class,
     *
     * The throttle describer documents a 429 with `Retry-After` on every throttled route, group throttles included.
     */
    'middleware_describers' => [
        \Illuminate\Routing\Middleware\ThrottleRequests::class => \Fnematov\ScrambleLaravelData\Support\MiddlewareDescribers\ThrottleRequestsDescriber::class,
    ],

    /*
     * Routes whose throttle 429 is not the documented error (a public endpoint the framework answers itself):
     * route name or URI patterns (`Str::is`) the throttle describer adds no 429 to. An action can opt out with
     * #[IgnoreResponse(429)] instead.
     */
    'throttle' => [
        'except' => [],
    ],

    /*
     * Describers for what a controller argument of a class brings to the operation (a header it reads, the
     * responses it fails with), keyed by the argument's class; each implements
     * \Fnematov\ScrambleLaravelData\Contracts\ArgumentDescriber. A subclass of the key matches too.
     *
     * \App\Http\ExpectedVersion::class => \App\OpenApi\ExpectedVersionDescriber::class,
     */
    'argument_describers' => [],

    /*
     * Parameters every operation takes and headers every response carries, written as arrays so the config
     * stays cacheable. A parameter the operation already documents is kept.
     *
     * 'global_parameters' => [
     *     ['name' => 'Accept-Language', 'in' => 'header', 'schema' => ['type' => 'string', 'enum' => ['en', 'fr']]],
     * ],
     * 'global_response_headers' => [
     *     'X-Request-Id' => ['description' => 'Correlation id.', 'required' => true, 'schema' => ['type' => 'string']],
     * ],
     */
    'global_parameters' => [],

    'global_response_headers' => [],

    /*
     * Error responses in your application's own shape. With a classifier (an
     * \Fnematov\ScrambleLaravelData\Contracts\ErrorClassifier) every exception it classifies becomes the
     * response component `components.responses.<code>`, whose body is `envelope`: a class implementing
     * \Fnematov\ScrambleLaravelData\Contracts\ErrorEnvelope, or any class Scramble documents (a Data class).
     * An exception it cannot classify keeps Scramble's own response (`default`) or is left out (`omit`).
     */
    'errors' => [
        'classifier' => null,
        'envelope' => null,
        'unclassified' => 'default',
    ],

    /*
     * Examples for every schema node that has none: component properties, parameters, request bodies and responses.
     */
    'examples' => [
        /*
         * \Fnematov\ScrambleLaravelData\Contracts\ExampleProvider classes, asked in order; the first non-null value
         * that satisfies the node's schema (type, format, enum, pattern, length, range) wins. Put your domain provider
         * before the generic one; an empty list adds no examples.
         */
        'providers' => [
            \Fnematov\ScrambleLaravelData\Support\Examples\GenericExampleProvider::class,
        ],
    ],

    /*
     * How Laravel Data properties the export cannot describe exactly are handled.
     */
    'laravel_data' => [
        /*
         * `array<string, T>`: `object` documents a JSON object of T (`additionalProperties`); `fail` stops the
         * export, since PHP serialises an empty map as `[]`, not `{}`.
         */
        'text_keyed_maps' => 'object',

        /*
         * A property whose type cannot be read (`mixed`, a union of several value types): `allow` documents it
         * untyped; `fail` stops the export and names the property.
         */
        'unresolved_types' => 'allow',

        /*
         * Give every response Data component an `examples` value built from its properties: a property's
         * `@example`, its default, the first enum case, the format (`date-time`, `email`, …) or a placeholder.
         */
        'examples' => true,

        /*
         * A default lazy property (`Lazy::create()`, `#[AutoLazy]`) is sent only when included: `optional` documents
         * it as an optional key; `hidden` leaves it out of the response schema unless a factory includes it by
         * default or `allowedRequestIncludes()` lets the client include it.
         */
        'default_lazy' => 'optional',

        /*
         * Your own list response classes, documented from a static factory that names the item class:
         *
         * \App\Http\ListResponse::class => [
         *     'factory' => 'of',
         *     'data_arg' => 0,
         *     'items_key' => 'data',
         *     'meta_key' => 'meta',
         *     'meta' => ['current_page' => 'int', 'total' => 'int', 'next_cursor' => '?string', 'totals' => '?template:1'],
         * ],
         */
        'list_envelopes' => [],

        /*
         * A \Fnematov\ScrambleLaravelData\Contracts\ResponseStatusResolver class deciding a Data response's status
         * when #[ResponseStatus] and laravel-data's own rule (POST → 201) do not.
         */
        'status_resolver' => null,
    ],

    'middleware' => [
        'web',
        RestrictedDocsAccess::class,
    ],

    'extensions' => [],

    /*
     * Automatically document API security (OpenAPI `security` / `securitySchemes`) based on route
     * middleware.
     *
     * Disabled by default. Uncomment the line below to enable `MiddlewareAuthSecurityStrategy`.
     * When at least one documented route uses middleware matching the configured patterns (by default
     * `auth` and `auth:*`), bearer auth is applied globally. Routes without matching middleware are
     * marked as public (`security: []`).
     *
     * Set to `null` explicitly to disable. If you already configure security manually via
     * `afterOpenApiGenerated` / `extendOpenApi`, keep this disabled to avoid duplicate schemes.
     *
     * Customize with a class-string or [class, options]:
     *
     * 'security_strategy' => [
     *     \Fnematov\ScrambleLaravelData\SecurityDocumentation\MiddlewareAuthSecurityStrategy::class,
     *     [
     *         'middleware' => ['auth', 'auth:*'],
     *         'scheme' => \Fnematov\ScrambleLaravelData\Support\Generator\SecurityScheme::http('bearer'),
     *     ],
     * ],
     */
    // 'security_strategy' => \Fnematov\ScrambleLaravelData\SecurityDocumentation\MiddlewareAuthSecurityStrategy::class,
    'security_strategy' => null,

    /*
     * Endpoint relations: where a request field comes from (`input_from`), which operations read a response
     * (`used_by`) and the usual flow (`next`, `before`), written as `x-relations`, OpenAPI links and a
     * Markdown section. Declare them with #[InputFrom], #[UserInput], #[Next], #[Before] on the action or
     * #[Source] on a Data property, or list RelationProvider classes here.
     */
    /*
     * `scramble:diff <base> <current>`: the breaking changes between two exported documents.
     */
    'diff' => [
        // Paths an agreed-removals line may never name, nor anything beneath them (an error-code enum, say).
        'append_only_paths' => [],

        // `x-*` keys read as prose (endpoint documentation), not as contract paths.
        'prose_extensions' => [],

        // What an agreed line's ticket must match, e.g. '/^[A-Z][A-Z0-9]*-\d+$/' for a Jira key.
        'ticket_pattern' => '/^\S+$/',
    ],

    'relations' => [
        'providers' => [],

        // Fail the export when a relation names a route that is not documented, instead of warning.
        'strict' => false,

        // Append the relations to the operation description as Markdown.
        'markdown' => true,

        // Infer relations from the document: `*_id` fields, `exists` rules and route parameters point at
        // the list of their resource; create, update and list lead to the show operation.
        'infer' => true,
    ],
];
