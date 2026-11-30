<?php

use Fnematov\ScrambleLaravelData\Attributes\InputFrom;
use Fnematov\ScrambleLaravelData\Generator;
use Fnematov\ScrambleLaravelData\Scramble;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\Validation\Exists;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;

function inferredRelationsTestSpec(): array
{
    config()->set('data.wrap', 'data');

    RouteFacade::get('api/inf/companies', [InferredRelationsTest_CompanyController::class, 'index']);
    RouteFacade::post('api/inf/companies', [InferredRelationsTest_CompanyController::class, 'store']);
    RouteFacade::get('api/inf/companies/{company}', [InferredRelationsTest_CompanyController::class, 'show']);
    RouteFacade::put('api/inf/companies/{company}', [InferredRelationsTest_CompanyController::class, 'update']);
    RouteFacade::get('api/inf/staff', [InferredRelationsTest_StaffController::class, 'index']);
    RouteFacade::post('api/inf/orders', [InferredRelationsTest_OrderController::class, 'store']);

    $config = Scramble::configure()
        ->useConfig(config('scramble'))
        ->routes(fn (Route $route) => str_starts_with($route->uri, 'api/inf/'));

    return json_decode(json_encode(app(Generator::class)->generate($config)->spec(config('scramble.openapi_version'))), true);
}

it('infers the source of an *_id field from the list of that resource, and of an exists rule from its table', function () {
    expect(inferredRelationsTestSpec()['paths']['/inf/orders']['post']['x-relations']['input_from'])->toBe([
        ['field' => 'manager_id', 'operationId' => 'staff.index', 'path' => 'data[].id'],
        ['field' => 'company_id', 'operationId' => 'companies.index', 'path' => 'data[].id', 'inferred' => true],
        ['field' => 'owner_id', 'operationId' => 'staff.index', 'path' => 'data[].id', 'inferred' => true],
    ]);
});

it('infers the source of a route parameter from the list of its resource', function () {
    expect(inferredRelationsTestSpec()['paths']['/inf/companies/{company}']['get']['x-relations']['input_from'])->toBe([
        ['field' => 'company', 'operationId' => 'companies.index', 'path' => 'data[].id', 'inferred' => true],
    ]);
});

it('infers the CRUD flow to the show operation', function () {
    $paths = inferredRelationsTestSpec()['paths'];

    expect($paths['/inf/companies']['post']['x-relations']['next'])->toBe([
        ['operationId' => 'companies.show', 'parameters' => ['company' => '$response.body#/data/id'], 'inferred' => true],
    ])
        ->and($paths['/inf/companies/{company}']['put']['x-relations']['next'])->toBe([
            ['operationId' => 'companies.show', 'parameters' => ['company' => '$request.path.company'], 'inferred' => true],
        ])
        ->and($paths['/inf/companies']['get']['x-relations']['next'])->toBe([
            ['operationId' => 'companies.show', 'parameters' => ['company' => '$response.body#/data/0/id'], 'inferred' => true],
        ]);
});

it('infers nothing when inference is off', function () {
    config()->set('scramble.relations.infer', false);

    expect(inferredRelationsTestSpec()['paths']['/inf/companies']['post'])->not->toHaveKey('x-relations');
});

class InferredRelationsTest_CompanyData extends Data
{
    public function __construct(public int $id, public string $name) {}
}

class InferredRelationsTest_OrderData extends Data
{
    public function __construct(
        public int $company_id,
        #[Exists('staff', 'id')]
        public int $owner_id,
        public int $manager_id,
        public int $region_id,
    ) {}
}

class InferredRelationsTest_CompanyController
{
    /**
     * @operationId companies.index
     *
     * @return DataCollection<int, InferredRelationsTest_CompanyData>
     */
    public function index(): DataCollection
    {
        return InferredRelationsTest_CompanyData::collect([], DataCollection::class);
    }

    /**
     * @operationId companies.store
     */
    public function store(InferredRelationsTest_CompanyData $data): InferredRelationsTest_CompanyData
    {
        return $data;
    }

    /**
     * @operationId companies.show
     */
    public function show(string $company): InferredRelationsTest_CompanyData
    {
        return new InferredRelationsTest_CompanyData(1, 'Acme');
    }

    /**
     * @operationId companies.update
     */
    public function update(string $company, InferredRelationsTest_CompanyData $data): InferredRelationsTest_CompanyData
    {
        return $data;
    }
}

class InferredRelationsTest_StaffController
{
    /**
     * @operationId staff.index
     *
     * @return DataCollection<int, InferredRelationsTest_CompanyData>
     */
    public function index(): DataCollection
    {
        return InferredRelationsTest_CompanyData::collect([], DataCollection::class);
    }
}

class InferredRelationsTest_OrderController
{
    /**
     * @operationId orders.store
     */
    #[InputFrom('manager_id', 'staff.index')]
    public function store(InferredRelationsTest_OrderData $data): void {}
}
