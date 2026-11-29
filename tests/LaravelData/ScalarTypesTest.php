<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\Validation\IP;
use Spatie\LaravelData\Attributes\WithCast;
use Spatie\LaravelData\Attributes\WithTransformer;
use Spatie\LaravelData\Casts\DateTimeInterfaceCast;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Transformers\DateTimeInterfaceTransformer;

function scalarTypesTestSchemas(): array
{
    return generateForRoute(fn () => RouteFacade::post('api/scalar-types', ScalarTypesTest_Controller::class))['components']['schemas'];
}

it('documents a DateTimeInterface property as a date-time', function () {
    expect(scalarTypesTestSchemas()['ScalarTypesTest_EventData']['properties']['at'])
        ->toBe(['type' => 'string', 'format' => 'date-time']);
});

it('documents the date format laravel-data writes and reads', function () {
    $schemas = scalarTypesTestSchemas();

    expect($schemas['ScalarTypesTest_EventData']['properties']['day'])->toBe(['type' => 'string', 'format' => 'date'])
        ->and($schemas['ScalarTypesTest_EventDataRequest']['properties']['day'])->toBe(['type' => 'string', 'format' => 'date-time'])
        ->and($schemas['ScalarTypesTest_EventDataRequest']['properties']['due'])->toBe(['type' => 'string', 'format' => 'date']);
});

it('documents mixed as any value', function () {
    expect(scalarTypesTestSchemas()['ScalarTypesTest_EventData']['properties']['meta'])->toEqual(new stdClass);
});

it('documents a scalar union as anyOf', function () {
    $properties = scalarTypesTestSchemas()['ScalarTypesTest_EventData']['properties'];

    expect($properties['ref'])->toBe(['type' => ['string', 'integer']])
        ->and($properties['code'])->toBe(['type' => ['string', 'integer', 'null']]);
});

it('documents the true and false types as boolean constants', function () {
    $properties = scalarTypesTestSchemas()['ScalarTypesTest_EventData']['properties'];

    expect($properties['accepted'])->toBe(['type' => 'boolean', 'const' => true])
        ->and($properties['archived'])->toBe(['type' => 'boolean', 'const' => false]);
});

it('documents #[IP] as either IP version', function () {
    expect(scalarTypesTestSchemas()['ScalarTypesTest_EventData']['properties']['ip'])->toBe([
        'anyOf' => [
            ['type' => 'string', 'format' => 'ipv4'],
            ['type' => 'string', 'format' => 'ipv6'],
        ],
    ]);
});

class ScalarTypesTest_EventData extends Data
{
    public function __construct(
        public DateTimeInterface $at,
        #[WithTransformer(DateTimeInterfaceTransformer::class, format: 'Y-m-d')]
        public CarbonImmutable $day,
        #[WithCast(DateTimeInterfaceCast::class, format: 'Y-m-d')]
        public CarbonImmutable $due,
        public mixed $meta,
        public int|string $ref,
        public int|string|null $code,
        public true $accepted,
        public false $archived,
        #[IP]
        public string $ip,
    ) {}
}

class ScalarTypesTest_Controller
{
    public function __invoke(ScalarTypesTest_EventData $data): ScalarTypesTest_EventData
    {
        return $data;
    }
}
