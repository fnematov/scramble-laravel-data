<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Contracts\PropertyMorphableData;

// PropertyMorphableData arrived in a later laravel-data 4.x than the lowest one supported.
if (interface_exists(PropertyMorphableData::class)) {
    require_once __DIR__.'/../Files/LaravelData/MorphFixtures.php';
}

function morphTestSchemas(): array
{
    $schemas = generateForRoute(fn () => RouteFacade::post('api/morph', MorphTest_Controller::class))['components']['schemas'];

    return json_decode(json_encode($schemas), true);
}

it('documents a property-morphable Data as oneOf its concrete classes', function () {
    expect(morphTestSchemas()['MorphTest_PaymentData'])->toBe([
        'oneOf' => [
            ['$ref' => '#/components/schemas/MorphTest_CardPaymentData'],
            ['$ref' => '#/components/schemas/MorphTest_CashPaymentData'],
        ],
        'discriminator' => [
            'propertyName' => 'kind',
            'mapping' => [
                'card' => '#/components/schemas/MorphTest_CardPaymentData',
                'cash' => '#/components/schemas/MorphTest_CashPaymentData',
            ],
        ],
        'title' => 'MorphTest_PaymentData',
    ]);
})->skip(! interface_exists(PropertyMorphableData::class), 'laravel-data without PropertyMorphableData');

it('documents the request side with the request components', function () {
    expect(morphTestSchemas()['MorphTest_PaymentDataRequest']['discriminator']['mapping'])->toBe([
        'card' => '#/components/schemas/MorphTest_CardPaymentDataRequest',
        'cash' => '#/components/schemas/MorphTest_CashPaymentDataRequest',
    ]);
})->skip(! interface_exists(PropertyMorphableData::class), 'laravel-data without PropertyMorphableData');

it('reads the discriminator values of an enum morph property from its cases', function () {
    expect(morphTestSchemas()['MorphTest_ShapeData']['discriminator'])->toBe([
        'propertyName' => 'shape',
        'mapping' => [
            'circle' => '#/components/schemas/MorphTest_CircleData',
            'square' => '#/components/schemas/MorphTest_SquareData',
        ],
    ]);
})->skip(! interface_exists(PropertyMorphableData::class), 'laravel-data without PropertyMorphableData');
