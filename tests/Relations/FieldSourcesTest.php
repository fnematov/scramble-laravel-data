<?php

use Fnematov\ScrambleLaravelData\Attributes\InputFrom;
use Fnematov\ScrambleLaravelData\Attributes\Source;
use Fnematov\ScrambleLaravelData\Generator;
use Fnematov\ScrambleLaravelData\Scramble;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

function fieldSourcesTestSpec(): array
{
    config()->set('scramble.relations.infer', false);

    RouteFacade::get('api/src/companies', [FieldSourcesTest_Controller::class, 'companies'])->name('src.companies');
    RouteFacade::post('api/src/orders', [FieldSourcesTest_Controller::class, 'store'])->name('src.orders.store');
    RouteFacade::get('api/src/orders', [FieldSourcesTest_Controller::class, 'index'])->name('src.orders.index');

    $config = Scramble::configure()
        ->useConfig(config('scramble'))
        ->routes(fn (Route $route) => str_starts_with($route->uri, 'api/src/'));

    return json_decode(json_encode(app(Generator::class)->generate($config)->spec(config('scramble.openapi_version'))), true);
}

it('marks a request body field with the operation its value comes from', function () {
    $spec = fieldSourcesTestSpec();

    expect($spec['components']['schemas']['FieldSourcesTest_OrderDataRequest']['properties']['company_id']['x-source'])
        ->toBe([['operationId' => 'src.companies', 'path' => 'data[].id']])
        ->and($spec['components']['schemas']['FieldSourcesTest_OrderDataRequest']['properties']['lines']['items'])
        ->toBe(['$ref' => '#/components/schemas/FieldSourcesTest_LineDataRequest'])
        ->and($spec['components']['schemas']['FieldSourcesTest_LineDataRequest']['properties']['product_id']['x-source'])
        ->toBe([['operationId' => 'src.companies', 'path' => 'data[].product_ids[]']]);
});

it('marks a query parameter with the operation its value comes from', function () {
    $parameters = collect(fieldSourcesTestSpec()['paths']['/src/orders']['get']['parameters'])->keyBy('name');

    expect($parameters['company_id']['x-source'])->toBe([['operationId' => 'src.companies', 'path' => 'data[].id']])
        ->and($parameters['page'])->not->toHaveKey('x-source');
});

class FieldSourcesTest_LineData extends Data
{
    public function __construct(
        public int $product_id,
    ) {}
}

class FieldSourcesTest_OrderData extends Data
{
    public function __construct(
        #[Source('src.companies')]
        public int $company_id,
        /** @var list<FieldSourcesTest_LineData> */
        public array $lines,
    ) {}
}

class FieldSourcesTest_CompanyData extends Data
{
    public function __construct(
        public int $id,
        /** @var list<int> */
        public array $product_ids,
    ) {}
}

class FieldSourcesTest_Controller
{
    /**
     * @operationId src.companies
     *
     * @return array<int, FieldSourcesTest_CompanyData>
     */
    public function companies(): array
    {
        return [];
    }

    /**
     * @operationId src.orders.store
     */
    #[InputFrom('lines[].product_id', 'src.companies', 'data[].product_ids[]')]
    public function store(FieldSourcesTest_OrderData $data): FieldSourcesTest_CompanyData
    {
        return new FieldSourcesTest_CompanyData(1, []);
    }

    /**
     * @operationId src.orders.index
     */
    #[InputFrom('company_id', 'src.companies')]
    public function index(\Illuminate\Http\Request $request): array
    {
        $request->validate(['company_id' => ['integer'], 'page' => ['integer']]);

        return [];
    }
}
