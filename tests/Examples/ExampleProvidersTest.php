<?php

use Fnematov\ScrambleLaravelData\Contracts\ExampleProvider;
use Fnematov\ScrambleLaravelData\Support\Examples\ExampleContext;
use Fnematov\ScrambleLaravelData\Support\Examples\GenericExampleProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Attributes\Validation\Url;
use Spatie\LaravelData\Data;

beforeEach(function () {
    $shipped = require __DIR__.'/../../config/scramble.php';

    config()->set('scramble.examples.providers', $shipped['examples']['providers']);
});

it('ships the generic provider on by default', function () {
    expect(config('scramble.examples.providers'))->toBe([GenericExampleProvider::class]);
});

function exampleProvidersTestDocument(): array
{
    $routes = [
        RouteFacade::get('api/example-providers/companies/{company}', [ExampleProvidersTest_Controller::class, 'show']),
        RouteFacade::post('api/example-providers/companies', [ExampleProvidersTest_Controller::class, 'store']),
        RouteFacade::get('api/example-providers/companies', [ExampleProvidersTest_Controller::class, 'index']),
        RouteFacade::put('api/example-providers/companies/{company}', [ExampleProvidersTest_Controller::class, 'update']),
    ];

    $uris = array_map(fn ($route) => $route->uri, $routes);

    $config = \Fnematov\ScrambleLaravelData\Scramble::configure()
        ->useConfig(config('scramble'))
        ->routes(fn (\Illuminate\Routing\Route $r) => in_array($r->uri, $uris, true));

    $spec = app()->make(\Fnematov\ScrambleLaravelData\Generator::class)->generate($config)->spec(config('scramble.openapi_version'));

    return json_decode(json_encode($spec), true);
}

/**
 * Every schema node in the document, with its JSON pointer.
 *
 * @return iterable<string, array<string, mixed>>
 */
function exampleProvidersTestSchemaNodes(array $document): iterable
{
    $walk = function (mixed $node, string $pointer) use (&$walk): iterable {
        if (! is_array($node)) {
            return;
        }

        if (isset($node['type']) || isset($node['$ref']) || isset($node['anyOf']) || isset($node['oneOf']) || isset($node['allOf'])) {
            yield $pointer => $node;
        }

        foreach ($node as $key => $child) {
            if ($key === 'examples' || $key === 'example' || $key === 'enum' || $key === 'default') {
                continue;
            }

            yield from $walk($child, $pointer.'/'.$key);
        }
    };

    yield from $walk($document['components']['schemas'] ?? [], '#/components/schemas');
    yield from $walk($document['paths'] ?? [], '#/paths');
}

/**
 * Whether a value satisfies a serialised schema node: type, format, enum, pattern, length and range.
 */
function exampleProvidersTestSatisfies(mixed $value, array $schema, array $document): bool
{
    if (isset($schema['$ref'])) {
        $name = substr($schema['$ref'], strlen('#/components/schemas/'));

        return isset($document['components']['schemas'][$name])
            && exampleProvidersTestSatisfies($value, $document['components']['schemas'][$name], $document);
    }

    foreach (['anyOf', 'oneOf'] as $combinator) {
        if (isset($schema[$combinator])) {
            foreach ($schema[$combinator] as $item) {
                if (exampleProvidersTestSatisfies($value, $item, $document)) {
                    return true;
                }
            }

            return false;
        }
    }

    if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
        return false;
    }

    $types = (array) ($schema['type'] ?? []);

    if ($value === null) {
        return in_array('null', $types, true);
    }

    $typeOk = $types === [] || collect($types)->contains(fn (string $type) => match ($type) {
        'string' => is_string($value),
        'integer' => is_int($value),
        'number' => is_int($value) || is_float($value),
        'boolean' => is_bool($value),
        'array' => is_array($value) && array_is_list($value),
        'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
        default => false,
    });

    if (! $typeOk) {
        return false;
    }

    if (is_string($value)) {
        $length = mb_strlen($value);

        if ((isset($schema['minLength']) && $length < $schema['minLength']) || (isset($schema['maxLength']) && $length > $schema['maxLength'])) {
            return false;
        }

        if (isset($schema['pattern']) && ! preg_match('/'.str_replace('/', '\/', $schema['pattern']).'/u', $value)) {
            return false;
        }

        $formatOk = match ($schema['format'] ?? '') {
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'uri', 'url' => filter_var($value, FILTER_VALIDATE_URL) !== false,
            'uuid' => (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value),
            'date' => DateTime::createFromFormat('!Y-m-d', $value)?->format('Y-m-d') === $value,
            'date-time' => (bool) preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/', $value),
            'ipv4' => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false,
            'ipv6' => filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false,
            default => true,
        };

        if (! $formatOk) {
            return false;
        }
    }

    if (is_int($value) || is_float($value)) {
        if ((isset($schema['minimum']) && $value < $schema['minimum']) || (isset($schema['maximum']) && $value > $schema['maximum'])) {
            return false;
        }
    }

    if (is_array($value) && array_is_list($value) && isset($schema['items'])) {
        foreach ($value as $item) {
            if (! exampleProvidersTestSatisfies($item, $schema['items'], $document)) {
                return false;
            }
        }
    }

    if (is_array($value) && ! array_is_list($value)) {
        foreach ($value as $key => $item) {
            if (isset($schema['properties'][$key]) && ! exampleProvidersTestSatisfies($item, $schema['properties'][$key], $document)) {
                return false;
            }
        }
    }

    return true;
}

function exampleProvidersTestIsPlaceholder(mixed $value): bool
{
    if (is_array($value)) {
        return collect($value)->contains(fn ($item) => exampleProvidersTestIsPlaceholder($item));
    }

    return is_string($value) && (bool) preg_match('/^(string)+s?t?r?i?n?g?$/', $value);
}

it('gives every scalar property, parameter and request field a realistic example that satisfies its schema', function () {
    $document = exampleProvidersTestDocument();

    $checked = 0;

    foreach (exampleProvidersTestSchemaNodes($document) as $pointer => $node) {
        foreach ($node['examples'] ?? [] as $example) {
            expect(exampleProvidersTestSatisfies($example, $node, $document))->toBeTrue("{$pointer} example ".json_encode($example).' breaks its schema')
                ->and(exampleProvidersTestIsPlaceholder($example))->toBeFalse("{$pointer} keeps a placeholder example ".json_encode($example));
            $checked++;
        }

        $isScalar = in_array(($node['type'] ?? null), ['string', 'integer', 'number', 'boolean'], true)
            || (is_array($node['type'] ?? null) && array_intersect($node['type'], ['string', 'integer', 'number', 'boolean']) !== []);

        if ($isScalar && ! isset($node['pattern']) && ($node['format'] ?? '') !== 'binary' && ! array_key_exists('default', $node) && ! array_key_exists('const', $node)) {
            expect($node)->toHaveKey('examples', message: "{$pointer} has no example");
        }
    }

    expect($checked)->toBeGreaterThan(20);
});

it('matches the example to the meaning of the field', function () {
    $schemas = exampleProvidersTestDocument()['components']['schemas'];
    $company = $schemas['ExampleProvidersTest_CompanyData']['properties'];

    expect($schemas['ExampleProvidersTest_Status']['examples'][0])->toBe('active');

    expect($company['id']['examples'][0])->toBeInt()->toBeGreaterThan(0)
        ->and($company['region_id']['examples'][0])->toBeInt()->toBeGreaterThan(0)
        ->and($company['email']['examples'][0])->toBe('user@example.com')
        ->and($company['website']['examples'][0])->toStartWith('https://')
        ->and($company['phone']['examples'][0])->toMatch('/^\+\d{9,15}$/')
        ->and($company['created_at']['examples'][0])->toBe('2024-01-31T12:00:00Z')
        ->and($company['status'])->not->toHaveKey('examples')
        ->and($company['is_active']['examples'][0])->toBeTrue()
        ->and($company['employees_count']['examples'][0])->toBeGreaterThanOrEqual(5)->toBeLessThanOrEqual(500)
        ->and($company['code'])->not->toHaveKey('examples');
});

it('reads the validation rules: a digits rule yields a numeric string of that length', function () {
    $document = exampleProvidersTestDocument();
    $body = $document['paths']['/example-providers/companies']['post']['requestBody']['content']['application/json']['schema']['properties'];

    expect($body['inn']['examples'][0])->toBe('123456789')
        ->and($body['items']['items']['properties']['sku']['examples'][0])->toBeString()->not->toBe('string');

    $perPage = collect($document['paths']['/example-providers/companies']['get']['parameters'])->firstWhere('name', 'per_page');

    expect($perPage['schema']['examples'][0])->toBeInt()->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(100);
});

it('recomputes the component example from the property examples', function () {
    $example = exampleProvidersTestDocument()['components']['schemas']['ExampleProvidersTest_CompanyData']['examples'][0];

    expect($example['email'])->toBe('user@example.com')
        ->and($example['name'])->not->toBe('string')
        ->and(exampleProvidersTestIsPlaceholder($example))->toBeFalse();
});

it('never puts an example beside a $ref and never renames a component', function () {
    $withProviders = exampleProvidersTestDocument();

    foreach (exampleProvidersTestSchemaNodes($withProviders) as $pointer => $node) {
        if (isset($node['$ref'])) {
            expect($node)->not->toHaveKey('examples', message: "{$pointer} has an example beside its \$ref");
        }
    }

    config()->set('scramble.examples.providers', []);

    expect(array_keys($withProviders['components']['schemas']))
        ->toBe(array_keys(exampleProvidersTestDocument()['components']['schemas']));
});

it('keeps a nullable scalar union collapsed to a type list and gives the node one example', function () {
    $property = exampleProvidersTestDocument()['components']['schemas']['ExampleProvidersTest_CompanyData']['properties']['external_ref'];

    expect($property)->not->toHaveKey('anyOf')
        ->and($property['type'])->toBeArray()->toContain('integer', 'string', 'null')
        ->and($property['examples'])->toHaveCount(1);
});

it('is deterministic', function () {
    expect(json_encode(exampleProvidersTestDocument()))->toBe(json_encode(exampleProvidersTestDocument()));
});

it('asks the configured providers in order, passes the field context and skips an example that breaks the schema', function () {
    ExampleProvidersTest_RecordingProvider::$contexts = [];

    config()->set('scramble.examples.providers', [
        ExampleProvidersTest_InvalidProvider::class,
        ExampleProvidersTest_RecordingProvider::class,
        GenericExampleProvider::class,
    ]);

    $document = exampleProvidersTestDocument();
    $company = $document['components']['schemas']['ExampleProvidersTest_CompanyData']['properties'];

    expect($company['legal_name']['examples'][0])->toBe('Acme LLC')
        ->and($company['name']['examples'][0])->not->toBe(-1);

    $inn = collect(ExampleProvidersTest_RecordingProvider::$contexts)
        ->first(fn (ExampleContext $context) => $context->name === 'inn' && $context->location === 'body');

    expect($inn)->not->toBeNull()
        ->and($inn->path)->toBe('inn')
        ->and($inn->type())->toBe('string')
        ->and($inn->rules)->toContain('digits:9');

    $legalName = collect(ExampleProvidersTest_RecordingProvider::$contexts)
        ->first(fn (ExampleContext $context) => $context->name === 'legal_name' && $context->location === 'component');

    expect($legalName->class)->toBe(ExampleProvidersTest_CompanyData::class)
        ->and($legalName->path)->toBe('legal_name');

    $sku = collect(ExampleProvidersTest_RecordingProvider::$contexts)
        ->first(fn (ExampleContext $context) => $context->name === 'sku');

    expect($sku->path)->toBe('items.*.sku');
});

it('leaves the schemas untouched when no provider is configured', function () {
    config()->set('scramble.examples.providers', []);

    $company = exampleProvidersTestDocument()['components']['schemas']['ExampleProvidersTest_CompanyData']['properties'];

    expect($company['email'])->not->toHaveKey('examples');
});

enum ExampleProvidersTest_Status: string
{
    case Active = 'active';
    case Blocked = 'blocked';
}

class ExampleProvidersTest_CompanyData extends Data
{
    public function __construct(
        public int $id,
        public int $region_id,
        public string $name,
        public string $legal_name,
        public string $email,
        #[Url]
        public string $website,
        public string $phone,
        public DateTimeInterface $created_at,
        public ExampleProvidersTest_Status $status,
        public bool $is_active,
        #[Min(5), Max(500)]
        public int $employees_count,
        #[Regex('/^[A-Z]{3}$/')]
        public string $code,
        public ?string $comment,
        public int|string|null $external_ref,
    ) {}
}

class ExampleProvidersTest_InvalidProvider implements ExampleProvider
{
    public function example(ExampleContext $context): mixed
    {
        return $context->name === 'name' ? -1 : null;
    }
}

class ExampleProvidersTest_RecordingProvider implements ExampleProvider
{
    /** @var list<ExampleContext> */
    public static array $contexts = [];

    public function example(ExampleContext $context): mixed
    {
        self::$contexts[] = $context;

        return $context->name === 'legal_name' ? 'Acme LLC' : null;
    }
}

class ExampleProvidersTest_Controller
{
    public function show(int $company): ExampleProvidersTest_CompanyData
    {
        return ExampleProvidersTest_CompanyData::from([]);
    }

    public function index(Request $request): ExampleProvidersTest_CompanyData
    {
        $request->validate([
            'per_page' => ['integer', 'min:1', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        return ExampleProvidersTest_CompanyData::from([]);
    }

    public function store(Request $request): ExampleProvidersTest_CompanyData
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'inn' => ['required', 'string', 'digits:9'],
            'email' => ['required', 'email'],
            'started_on' => ['date'],
            'items' => ['array'],
            'items.*.sku' => ['required', 'string', 'max:32'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        return ExampleProvidersTest_CompanyData::from([]);
    }

    public function update(Request $request, int $company): ExampleProvidersTest_CompanyData
    {
        $request->validate([
            'name' => ['string', 'min:3', 'max:255'],
            'website' => ['url'],
        ]);

        return ExampleProvidersTest_CompanyData::from([]);
    }
}
