<?php

use Fnematov\ScrambleLaravelData\Attributes\InputFrom;
use Fnematov\ScrambleLaravelData\Attributes\UserInput;
use Fnematov\ScrambleLaravelData\Generator;
use Fnematov\ScrambleLaravelData\Scramble;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

/**
 * @return array{spec: array<string, mixed>, diagnostics: list<string>}
 */
function relationPathsTestGenerate(string $action): array
{
    config()->set('scramble.relations.infer', false);

    RouteFacade::get('api/paths/companies', [RelationPathsTest_CompanyController::class, 'index'])->name('companies.index');
    RouteFacade::post('api/paths/orders', [RelationPathsTest_OrderController::class, $action])->name('orders.store');

    $config = Scramble::configure()
        ->useConfig(config('scramble'))
        ->routes(fn (Route $route) => str_starts_with($route->uri, 'api/paths/'));

    $result = app(Generator::class)->generate($config);

    return [
        'spec' => json_decode(json_encode($result->spec(config('scramble.openapi_version'))), true),
        'diagnostics' => $result->diagnostics->map(fn ($d) => $d->message())->values()->all(),
    ];
}

it('accepts fields the request has and source paths the source response has', function () {
    $result = relationPathsTestGenerate('valid');

    expect(array_values(array_filter($result['diagnostics'], fn (string $m) => str_contains($m, 'orders.store'))))->toBe([])
        ->and($result['spec']['paths']['/paths/orders']['post']['x-relations']['input_from'])->toHaveCount(3);
});

it('warns about a field the request does not have', function () {
    expect(relationPathsTestGenerate('unknownField')['diagnostics'])
        ->toContain("orders.store: the relation names the field 'manager_id', which the request does not have; it is kept as written");
});

it('warns about a source path the source response does not have', function () {
    expect(relationPathsTestGenerate('unknownPath')['diagnostics'])
        ->toContain("orders.store: the source path 'data[].uuid' of 'company_id' is not in the response of companies.index; it is kept as written");
});

it('fails on a missing field in strict mode', function () {
    config()->set('scramble.relations.strict', true);

    relationPathsTestGenerate('unknownField');
})->throws(LogicException::class, "orders.store: the relation names the field 'manager_id', which the request does not have.");

class RelationPathsTest_LineData extends Data
{
    public function __construct(public int $product_id) {}
}

class RelationPathsTest_OrderData extends Data
{
    /**
     * @param  list<RelationPathsTest_LineData>  $lines
     */
    public function __construct(
        public int $company_id,
        public string $note,
        public array $lines,
    ) {}
}

class RelationPathsTest_CompanyData extends Data
{
    public function __construct(public int $id) {}
}

class RelationPathsTest_CompanyListData extends Data
{
    /**
     * @param  list<RelationPathsTest_CompanyData>  $data
     */
    public function __construct(public array $data) {}
}

class RelationPathsTest_CompanyController
{
    /**
     * @operationId companies.index
     */
    public function index(): RelationPathsTest_CompanyListData
    {
        return new RelationPathsTest_CompanyListData([]);
    }
}

class RelationPathsTest_OrderController
{
    /**
     * @operationId orders.store
     */
    #[UserInput('note')]
    #[InputFrom('company_id', 'companies.index', 'data[].id')]
    #[InputFrom('lines[].product_id', 'companies.index', 'data[].id')]
    public function valid(RelationPathsTest_OrderData $data): void {}

    /**
     * @operationId orders.store
     */
    #[InputFrom('manager_id', 'companies.index', 'data[].id')]
    public function unknownField(RelationPathsTest_OrderData $data): void {}

    /**
     * @operationId orders.store
     */
    #[InputFrom('company_id', 'companies.index', 'data[].uuid')]
    public function unknownPath(RelationPathsTest_OrderData $data): void {}
}
