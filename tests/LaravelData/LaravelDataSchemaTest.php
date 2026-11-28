<?php

use Fnematov\ScrambleLaravelData\Support\LaravelData\DataListResponse;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Data;

it('documents a returned Data class as a component', function () {
    $openApi = generateForRoute(fn () => RouteFacade::get('api/laravel-data/show', [LaravelDataSchemaTest_Controller::class, 'show']));

    expect($openApi['components']['schemas'])->toHaveKeys(['LaravelDataSchemaTest_UserData', 'LaravelDataSchemaTest_AddressData'])
        ->and($openApi['components']['schemas']['LaravelDataSchemaTest_UserData']['properties'])->toMatchArray([
            'id' => ['type' => 'integer'],
            'name' => ['type' => 'string', 'maxLength' => 50],
            'status' => ['$ref' => '#/components/schemas/LaravelDataSchemaTest_Status'],
            'address' => ['$ref' => '#/components/schemas/LaravelDataSchemaTest_AddressData'],
        ])
        ->and($openApi['paths']['/laravel-data/show']['get']['responses']['200']['content']['application/json']['schema'])
        ->toBe(['$ref' => '#/components/schemas/LaravelDataSchemaTest_UserData']);
});

it('documents a Data request body', function () {
    $openApi = generateForRoute(fn () => RouteFacade::post('api/laravel-data/store', [LaravelDataSchemaTest_Controller::class, 'store']));

    expect($openApi['paths']['/laravel-data/store']['post'])->toHaveKey('requestBody');
});

it('documents a DataListResponse as an items array', function () {
    $openApi = generateForRoute(fn () => RouteFacade::get('api/laravel-data/index', [LaravelDataSchemaTest_Controller::class, 'index']));

    expect($openApi['paths']['/laravel-data/index']['get']['responses']['200']['content']['application/json']['schema']['properties']['items'])
        ->toBe(['type' => 'array', 'items' => ['$ref' => '#/components/schemas/LaravelDataSchemaTest_UserData']]);
});

enum LaravelDataSchemaTest_Status: string
{
    case Active = 'active';
    case Blocked = 'blocked';
}

class LaravelDataSchemaTest_AddressData extends Data
{
    public function __construct(
        public string $city,
    ) {}
}

class LaravelDataSchemaTest_UserData extends Data
{
    public function __construct(
        public int $id,
        #[Max(50)]
        public string $name,
        public LaravelDataSchemaTest_Status $status,
        public LaravelDataSchemaTest_AddressData $address,
    ) {}
}

class LaravelDataSchemaTest_Controller
{
    public function show(): LaravelDataSchemaTest_UserData
    {
        return LaravelDataSchemaTest_UserData::from([]);
    }

    public function store(LaravelDataSchemaTest_UserData $data): LaravelDataSchemaTest_UserData
    {
        return $data;
    }

    /** @return DataListResponse<LaravelDataSchemaTest_UserData> */
    public function index(): DataListResponse
    {
        return DataListResponse::from(LaravelDataSchemaTest_UserData::class, []);
    }
}
