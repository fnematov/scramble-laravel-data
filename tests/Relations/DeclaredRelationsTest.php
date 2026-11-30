<?php

use Fnematov\ScrambleLaravelData\Attributes\Before;
use Fnematov\ScrambleLaravelData\Attributes\InputFrom;
use Fnematov\ScrambleLaravelData\Attributes\Next;
use Fnematov\ScrambleLaravelData\Attributes\Source;
use Fnematov\ScrambleLaravelData\Attributes\UserInput;
use Fnematov\ScrambleLaravelData\Contracts\RelationProvider;
use Fnematov\ScrambleLaravelData\Generator;
use Fnematov\ScrambleLaravelData\Scramble;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

function declaredRelationsTestSpec(): array
{
    config()->set('scramble.relations.infer', false);

    RouteFacade::get('api/rel/companies', [DeclaredRelationsTest_CompanyController::class, 'index'])->name('companies.index');
    RouteFacade::get('api/rel/companies/{company}', [DeclaredRelationsTest_CompanyController::class, 'show'])->name('companies.show');
    RouteFacade::post('api/rel/orders', [DeclaredRelationsTest_OrderController::class, 'store'])->name('orders.store');
    RouteFacade::post('api/rel/orders/{order}/approve', [DeclaredRelationsTest_OrderController::class, 'approve'])->name('orders.approve');

    $config = Scramble::configure()
        ->useConfig(config('scramble'))
        ->routes(fn (Route $route) => str_starts_with($route->uri, 'api/rel/'));

    $spec = app(Generator::class)->generate($config)->spec(config('scramble.openapi_version'));

    return json_decode(json_encode($spec), true);
}

function declaredRelationsTestOperation(array $spec, string $path, string $method): array
{
    return $spec['paths'][$path][$method];
}

it('documents where a request field comes from, declared on the action or the Data property', function () {
    $relations = declaredRelationsTestOperation(declaredRelationsTestSpec(), '/rel/orders', 'post')['x-relations'];

    expect($relations['input_from'])->toBe([
        ['field' => 'note', 'user_input' => true],
        ['field' => 'manager_id', 'operationId' => 'staff.lookup', 'path' => 'data[].id', 'note' => 'From the staff picker.'],
        ['field' => 'company_id', 'operationId' => 'companies.index', 'path' => 'data[].id'],
    ]);
});

it('lists the operations that use a response, as the reverse of their sources', function () {
    expect(declaredRelationsTestOperation(declaredRelationsTestSpec(), '/rel/companies', 'get')['x-relations']['used_by'])
        ->toBe([['operationId' => 'orders.store', 'field' => 'company_id']]);
});

it('documents the flow as x-relations and a response link', function () {
    $operation = declaredRelationsTestOperation(declaredRelationsTestSpec(), '/rel/orders', 'post');

    expect($operation['x-relations']['next'])->toBe([
        ['operationId' => 'orders.approve', 'why' => 'Send the order for approval.', 'parameters' => ['order' => '$response.body#/data/id']],
    ])
        ->and($operation['x-relations']['before'])->toBe([['operationId' => 'companies.index', 'why' => 'Pick the company.']])
        ->and($operation['responses']['201']['links'])->toEqual([
            'orders.approve' => [
                'operationId' => 'orders.approve',
                'parameters' => ['order' => '$response.body#/data/id'],
                'description' => 'Send the order for approval.',
            ],
        ]);
});

it('adds a Markdown section for viewers that do not render x-relations', function () {
    expect(declaredRelationsTestOperation(declaredRelationsTestSpec(), '/rel/orders', 'post')['description'])
        ->toContain("**Input from**\n\n- `note` — user input")
        ->toContain("\n- `company_id` ← [`companies.index`](/operations/companies.index) `data[].id`")
        ->toContain("**Next**\n\n- [`orders.approve`](/operations/orders.approve) — Send the order for approval.")
        ->not->toContain('(#/operations/');
});

it('links operations in the Markdown section by the anchor Fabric routes to when Fabric renders the docs', function () {
    config()->set('scramble.renderer', 'fabric');

    expect(declaredRelationsTestOperation(declaredRelationsTestSpec(), '/rel/orders', 'post')['description'])
        ->toContain("\n- `company_id` ← [`companies.index`](#operations/companies.index) `data[].id`")
        ->not->toContain('(#/operations/');
});

it('links operations in the Markdown section by the navigation id Scalar routes to when Scalar renders the docs', function () {
    config()->set('scramble.renderer', 'scalar');

    expect(declaredRelationsTestOperation(declaredRelationsTestSpec(), '/rel/orders', 'post')['description'])
        ->toContain("\n- `company_id` ← [`companies.index`](#tag/declaredrelationstest-company/GET/rel/companies) `data[].id`")
        ->toContain("**Next**\n\n- [`orders.approve`](#tag/declaredrelationstest-order/POST/rel/orders/%7Border%7D/approve) — Send the order for approval.")
        ->not->toContain('operations/');
});

it('links operations in the Markdown section the Stoplight Elements way under a renderer it does not know', function () {
    config()->set('scramble.renderer', 'custom');

    expect(declaredRelationsTestOperation(declaredRelationsTestSpec(), '/rel/orders', 'post')['description'])
        ->toContain('[`companies.index`](/operations/companies.index)');
});

it('reads relations from a configured provider', function () {
    config()->set('scramble.relations.providers', [DeclaredRelationsTest_Provider::class]);

    expect(declaredRelationsTestOperation(declaredRelationsTestSpec(), '/rel/companies/{company}', 'get')['x-relations']['before'])
        ->toBe([['operationId' => 'companies.index', 'why' => 'From the list.']]);
});

it('warns about a relation to an unknown route, and fails in strict mode', function () {
    config()->set('scramble.relations.strict', true);

    declaredRelationsTestSpec();
})->throws(LogicException::class, "orders.store: the relation names 'staff.lookup', which is not a documented route");

class DeclaredRelationsTest_OrderData extends Data
{
    public function __construct(
        #[Source('companies.index')]
        public int $company_id,
        public int $manager_id,
        public string $note,
    ) {}
}

class DeclaredRelationsTest_CompanyData extends Data
{
    public function __construct(public int $id) {}
}

class DeclaredRelationsTest_CompanyController
{
    /**
     * @operationId companies.index
     *
     * @return array<int, DeclaredRelationsTest_CompanyData>
     */
    public function index(): array
    {
        return [];
    }

    /**
     * @operationId companies.show
     */
    public function show(string $company): DeclaredRelationsTest_CompanyData
    {
        return new DeclaredRelationsTest_CompanyData(1);
    }
}

class DeclaredRelationsTest_OrderController
{
    /**
     * @operationId orders.store
     */
    #[UserInput('note')]
    #[InputFrom('manager_id', 'staff.lookup', note: 'From the staff picker.')]
    #[Next('orders.approve', why: 'Send the order for approval.', parameters: ['order' => '$response.body#/data/id'])]
    #[Before('companies.index', why: 'Pick the company.')]
    public function store(DeclaredRelationsTest_OrderData $data): DeclaredRelationsTest_CompanyData
    {
        return new DeclaredRelationsTest_CompanyData(1);
    }

    /**
     * @operationId orders.approve
     */
    public function approve(string $order): void {}
}

class DeclaredRelationsTest_Provider implements RelationProvider
{
    public function relations(Route $route): iterable
    {
        if ($route->getName() === 'companies.show') {
            yield new Before('companies.index', why: 'From the list.');
        }
    }
}
