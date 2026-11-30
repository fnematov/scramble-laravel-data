<?php

use Fnematov\ScrambleLaravelData\Attributes\SchemaName;
use Fnematov\ScrambleLaravelData\Tests\Files\LaravelData\Billing\AddressData as BillingAddressData;
use Fnematov\ScrambleLaravelData\Tests\Files\LaravelData\Shipping\AddressData as ShippingAddressData;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;

it('documents the request body and the response as separate components', function () {
    $openApi = generateForRoute(fn () => RouteFacade::post('api/components/store', [RequestComponentsTest_Controller::class, 'store']));
    $operation = $openApi['paths']['/components/store']['post'];

    expect($operation['requestBody']['content']['application/json']['schema'])
        ->toBe(['$ref' => '#/components/schemas/RequestComponentsTest_OrderDataRequest'])
        ->and(collect($operation['responses'])->first()['content']['application/json']['schema'])
        ->toBe(['$ref' => '#/components/schemas/RequestComponentsTest_OrderData'])
        ->and(array_keys($openApi['components']['schemas']['RequestComponentsTest_OrderDataRequest']['properties']))
        ->toBe(['order_number', 'line'])
        ->and(array_keys($openApi['components']['schemas']['RequestComponentsTest_OrderData']['properties']))
        ->toBe(['number', 'line']);
});

it('references nested request data through its own request component', function () {
    $openApi = generateForRoute(fn () => RouteFacade::post('api/components/store', [RequestComponentsTest_Controller::class, 'store']));

    expect($openApi['components']['schemas']['RequestComponentsTest_OrderDataRequest']['properties']['line'])
        ->toBe(['$ref' => '#/components/schemas/RequestComponentsTest_LineDataRequest'])
        ->and(array_keys($openApi['components']['schemas']['RequestComponentsTest_LineDataRequest']['properties']))
        ->toBe(['sku_code']);
});

it('keeps request data with the same short name in different namespaces apart', function () {
    $openApi = generateForRoute(fn () => RouteFacade::post('api/components/addresses', [RequestComponentsTest_Controller::class, 'addresses']));

    $properties = $openApi['components']['schemas']['RequestComponentsTest_AddressesDataRequest']['properties'];

    expect($properties['billing']['$ref'])->not->toBe($properties['shipping']['$ref']);
});

it('names a request component from the input name of SchemaName', function () {
    $openApi = generateForRoute(fn () => RouteFacade::post('api/components/named', [RequestComponentsTest_Controller::class, 'named']));

    expect($openApi['paths']['/components/named']['post']['requestBody']['content']['application/json']['schema'])
        ->toBe(['$ref' => '#/components/schemas/NewNamed'])
        ->and($openApi['components']['schemas'])->toHaveKeys(['Named', 'NewNamed']);
});

class RequestComponentsTest_LineData extends Data
{
    public function __construct(
        #[MapInputName('sku_code')]
        public string $sku,
    ) {}
}

class RequestComponentsTest_OrderData extends Data
{
    public function __construct(
        #[MapInputName('order_number')]
        public string $number,
        public RequestComponentsTest_LineData $line,
    ) {}
}

class RequestComponentsTest_AddressesData extends Data
{
    public function __construct(
        public BillingAddressData $billing,
        public ShippingAddressData $shipping,
    ) {}
}

#[SchemaName('Named', input: 'NewNamed')]
class RequestComponentsTest_NamedData extends Data
{
    public function __construct(
        public string $title,
    ) {}
}

class RequestComponentsTest_Controller
{
    public function store(RequestComponentsTest_OrderData $data): RequestComponentsTest_OrderData
    {
        return $data;
    }

    public function addresses(RequestComponentsTest_AddressesData $data): void {}

    public function named(RequestComponentsTest_NamedData $data): RequestComponentsTest_NamedData
    {
        return $data;
    }
}
