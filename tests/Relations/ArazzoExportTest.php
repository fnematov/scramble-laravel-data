<?php

use Fnematov\ScrambleLaravelData\Attributes\Next;
use Fnematov\ScrambleLaravelData\Console\Commands\ExportDocumentation;
use Fnematov\ScrambleLaravelData\Scramble;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

use function Pest\Laravel\artisan;

function arazzoExportTestRun(): array
{
    config()->set('scramble.relations.infer', false);

    RouteFacade::post('api/flow/orders', [ArazzoExportTest_Controller::class, 'store'])->name('flow.orders.store');
    RouteFacade::post('api/flow/orders/{order}/approve', [ArazzoExportTest_Controller::class, 'approve'])->name('flow.orders.approve');
    RouteFacade::get('api/flow/orders/{order}/agreements', [ArazzoExportTest_Controller::class, 'agreements'])->name('flow.orders.agreements');
    Scramble::routes(fn (Route $route) => str_starts_with($route->uri, 'api/flow/'));

    $directory = sys_get_temp_dir().'/scramble-arazzo-'.bin2hex(random_bytes(4));
    mkdir($directory);

    try {
        artisan(ExportDocumentation::class, ['--path' => "{$directory}/api.json", '--arazzo' => "{$directory}/api.arazzo.json"])
            ->expectsOutputToContain("Arazzo workflows exported to {$directory}/api.arazzo.json.")
            ->assertOk();

        return json_decode((string) file_get_contents("{$directory}/api.arazzo.json"), true);
    } finally {
        array_map('unlink', glob("{$directory}/*") ?: []);
        rmdir($directory);
    }
}

it('exports the declared flows as an Arazzo workflow over the OpenAPI document', function () {
    $arazzo = arazzoExportTestRun();

    expect($arazzo['arazzo'])->toBe('1.0.1')
        ->and($arazzo['sourceDescriptions'])->toBe([['name' => 'api', 'url' => 'api.json', 'type' => 'openapi']])
        ->and($arazzo['workflows'])->toHaveCount(1)
        ->and($arazzo['workflows'][0]['workflowId'])->toBe('flow_orders_store')
        ->and(array_column($arazzo['workflows'][0]['steps'], 'operationId'))
        ->toBe(['flow.orders.store', 'flow.orders.approve', 'flow.orders.agreements']);
});

it('passes a response value of one step to the parameter of the next', function () {
    $steps = arazzoExportTestRun()['workflows'][0]['steps'];

    expect($steps[0]['outputs'])->toBe(['order' => '$response.body#/data/id'])
        ->and($steps[1]['description'])->toBe('Send the order for approval.')
        ->and($steps[1]['parameters'])->toBe([['name' => 'order', 'in' => 'path', 'value' => '$steps.flow_orders_store.outputs.order']])
        ->and($steps[1]['outputs'])->toBe(['order' => '$request.path.order'])
        ->and($steps[2]['parameters'])->toBe([['name' => 'order', 'in' => 'path', 'value' => '$steps.flow_orders_approve.outputs.order']]);
});

class ArazzoExportTest_OrderData extends Data
{
    public function __construct(public int $id) {}
}

class ArazzoExportTest_Controller
{
    /**
     * @operationId flow.orders.store
     */
    #[Next('flow.orders.approve', why: 'Send the order for approval.', parameters: ['order' => '$response.body#/data/id'])]
    public function store(): ArazzoExportTest_OrderData
    {
        return new ArazzoExportTest_OrderData(1);
    }

    /**
     * @operationId flow.orders.approve
     */
    #[Next('flow.orders.agreements', why: 'Show the signed agreements.', parameters: ['order' => '$request.path.order'])]
    public function approve(string $order): void {}

    /**
     * @operationId flow.orders.agreements
     */
    public function agreements(string $order): array
    {
        return [];
    }
}
