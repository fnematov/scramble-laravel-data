<?php

use Carbon\CarbonImmutable;
use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Scramble;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type as OpenApiType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

it('applies a user type extension to a Data property', function () {
    Scramble::registerExtension(TypeTransformerDelegationTest_MoneyToSchema::class);

    $schema = generateForRoute(fn () => RouteFacade::get('api/delegation/show', [TypeTransformerDelegationTest_Controller::class, 'show']))['components']['schemas']['TypeTransformerDelegationTest_PriceData'];

    expect($schema['properties']['amount'])->toBe(['type' => 'integer', 'description' => 'Amount in tiyin.'])
        ->and($schema['properties']['previous'])->toBe([
            'type' => 'array',
            'items' => ['type' => 'integer', 'description' => 'Amount in tiyin.'],
        ]);
});

it('references a backed enum property through its enum component', function () {
    $openApi = generateForRoute(fn () => RouteFacade::get('api/delegation/show', [TypeTransformerDelegationTest_Controller::class, 'show']));

    expect($openApi['components']['schemas']['TypeTransformerDelegationTest_PriceData']['properties']['currency'])
        ->toBe(['$ref' => '#/components/schemas/TypeTransformerDelegationTest_Currency'])
        ->and($openApi['components']['schemas']['TypeTransformerDelegationTest_Currency'])
        ->toMatchArray(['type' => 'string', 'enum' => ['UZS', 'USD']]);
});

it('keeps date properties as date-time strings', function () {
    $schema = generateForRoute(fn () => RouteFacade::get('api/delegation/show', [TypeTransformerDelegationTest_Controller::class, 'show']))['components']['schemas']['TypeTransformerDelegationTest_PriceData'];

    expect($schema['properties']['pricedAt'])->toBe(['type' => 'string', 'format' => 'date-time']);
});

enum TypeTransformerDelegationTest_Currency: string
{
    case Uzs = 'UZS';
    case Usd = 'USD';
}

final class TypeTransformerDelegationTest_Money
{
    public function __construct(public int $tiyin) {}
}

class TypeTransformerDelegationTest_MoneyToSchema extends TypeToSchemaExtension
{
    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType && $type->isInstanceOf(TypeTransformerDelegationTest_Money::class);
    }

    public function toSchema(Type $type): OpenApiType
    {
        return (new IntegerType)->setDescription('Amount in tiyin.');
    }
}

class TypeTransformerDelegationTest_PriceData extends Data
{
    public function __construct(
        public TypeTransformerDelegationTest_Money $amount,
        /** @var list<TypeTransformerDelegationTest_Money> */
        public array $previous,
        public TypeTransformerDelegationTest_Currency $currency,
        public CarbonImmutable $pricedAt,
    ) {}
}

class TypeTransformerDelegationTest_Controller
{
    public function show(): TypeTransformerDelegationTest_PriceData
    {
        return TypeTransformerDelegationTest_PriceData::from([]);
    }
}
