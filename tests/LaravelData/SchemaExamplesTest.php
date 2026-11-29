<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\Validation\Email;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Data;

function schemaExamplesTestSchemas(): array
{
    $schemas = generateForRoute(fn () => RouteFacade::get('api/schema-examples', [SchemaExamplesTest_Controller::class, 'show']))['components']['schemas'];

    return json_decode(json_encode($schemas), true);
}

it('builds an example for a Data component from its property types, docs, defaults and enums', function () {
    expect(schemaExamplesTestSchemas()['SchemaExamplesTest_UserData']['examples'])->toBe([[
        'id' => 42,
        'name' => 'string',
        'email' => 'user@example.com',
        'status' => 'active',
        'active' => true,
        'score' => 1.5,
        'createdAt' => '2024-01-31T12:00:00Z',
        'address' => ['city' => 'string', 'zip' => 'string'],
        'tags' => ['string'],
        'perPage' => 15,
    ]]);
});

it('builds the example of a nested Data component too', function () {
    expect(schemaExamplesTestSchemas()['SchemaExamplesTest_AddressData']['examples'])->toBe([['city' => 'string', 'zip' => 'string']]);
});

it('builds no example when scramble.laravel_data.examples is off', function () {
    config()->set('scramble.laravel_data.examples', false);

    expect(schemaExamplesTestSchemas()['SchemaExamplesTest_UserData'])->not->toHaveKey('examples');
});

enum SchemaExamplesTest_Status: string
{
    case Active = 'active';
    case Blocked = 'blocked';
}

class SchemaExamplesTest_AddressData extends Data
{
    public function __construct(
        public string $city,
        public ?string $zip,
    ) {}
}

class SchemaExamplesTest_UserData extends Data
{
    public function __construct(
        /** @example 42 */
        public int $id,
        public string $name,
        #[Email]
        public string $email,
        public SchemaExamplesTest_Status $status,
        public bool $active,
        public float $score,
        public DateTimeInterface $createdAt,
        public SchemaExamplesTest_AddressData $address,
        /** @var list<string> */
        public array $tags,
        #[Regex('/^[A-Z]{3}$/')]
        public string $code,
        public ?SchemaExamplesTest_UserData $parent = null,
        public int $perPage = 15,
    ) {}
}

class SchemaExamplesTest_Controller
{
    public function show(): SchemaExamplesTest_UserData
    {
        return SchemaExamplesTest_UserData::from([]);
    }
}
