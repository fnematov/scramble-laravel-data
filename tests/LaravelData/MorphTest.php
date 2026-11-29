<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\PropertyForMorph;
use Spatie\LaravelData\Contracts\PropertyMorphableData;
use Spatie\LaravelData\Data;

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
});

it('documents the request side with the request components', function () {
    expect(morphTestSchemas()['MorphTest_PaymentDataRequest']['discriminator']['mapping'])->toBe([
        'card' => '#/components/schemas/MorphTest_CardPaymentDataRequest',
        'cash' => '#/components/schemas/MorphTest_CashPaymentDataRequest',
    ]);
});

it('reads the discriminator values of an enum morph property from its cases', function () {
    expect(morphTestSchemas()['MorphTest_ShapeData']['discriminator'])->toBe([
        'propertyName' => 'shape',
        'mapping' => [
            'circle' => '#/components/schemas/MorphTest_CircleData',
            'square' => '#/components/schemas/MorphTest_SquareData',
        ],
    ]);
});

enum MorphTest_Shape: string
{
    case Circle = 'circle';
    case Square = 'square';
}

abstract class MorphTest_PaymentData extends Data implements PropertyMorphableData
{
    public function __construct(
        #[PropertyForMorph]
        public string $kind,
    ) {}

    public static function morph(array $properties): ?string
    {
        return match ($properties['kind']) {
            'card' => MorphTest_CardPaymentData::class,
            'cash' => MorphTest_CashPaymentData::class,
            default => null,
        };
    }
}

class MorphTest_CardPaymentData extends MorphTest_PaymentData
{
    public function __construct(string $kind, public string $pan)
    {
        parent::__construct($kind);
    }
}

class MorphTest_CashPaymentData extends MorphTest_PaymentData
{
    public function __construct(string $kind, public int $change)
    {
        parent::__construct($kind);
    }
}

abstract class MorphTest_ShapeData extends Data implements PropertyMorphableData
{
    public function __construct(
        #[PropertyForMorph]
        public MorphTest_Shape $shape,
    ) {}

    public static function morph(array $properties): ?string
    {
        return $properties['shape'] === MorphTest_Shape::Circle ? MorphTest_CircleData::class : MorphTest_SquareData::class;
    }
}

class MorphTest_CircleData extends MorphTest_ShapeData {}

class MorphTest_SquareData extends MorphTest_ShapeData {}

class MorphTest_OrderData extends Data
{
    public function __construct(
        public MorphTest_PaymentData $payment,
        public MorphTest_ShapeData $shape,
    ) {}
}

class MorphTest_Controller
{
    public function __invoke(MorphTest_OrderData $data): MorphTest_OrderData
    {
        return $data;
    }
}
