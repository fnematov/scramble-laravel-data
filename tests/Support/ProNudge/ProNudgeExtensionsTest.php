<?php

use Fnematov\ScrambleLaravelData\Console\Commands\AnalyzeDocumentation;
use Fnematov\ScrambleLaravelData\Console\Commands\ExportDocumentation;
use Fnematov\ScrambleLaravelData\Diagnostics\DiagnosticSeverity;
use Fnematov\ScrambleLaravelData\Diagnostics\GenericDiagnostic;
use Fnematov\ScrambleLaravelData\Generator;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Scramble;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route as RouteFacade;

use function Pest\Laravel\artisan;

require_once __DIR__.'/stubs/LaravelData.php';
require_once __DIR__.'/stubs/QueryBuilder.php';

it('does not nudge for endpoints returning or accepting Laravel Data', function () {
    Scramble::routes(fn (Route $r) => str_starts_with($r->uri, 'api/pro-nudge'));

    RouteFacade::get('api/pro-nudge/data-return', [ProNudge_DataReturn_Controller::class, 'index']);
    RouteFacade::post('api/pro-nudge/data-request', [ProNudge_DataRequest_Controller::class, 'store']);

    $result = app(Generator::class)->generate(Scramble::getGeneratorConfig(Scramble::DEFAULT_API));

    expect($result->proNudge()->message())->toBeNull();
});

it('does not nudge for endpoints using Spatie Query Builder, which this package documents itself', function () {
    Scramble::routes(fn (Route $r) => str_starts_with($r->uri, 'api/pro-nudge'));

    RouteFacade::get('api/pro-nudge/query-builder', [ProNudge_QueryBuilder_Controller::class, 'index']);
    RouteFacade::get('api/pro-nudge/plain', [ProNudge_Plain_Controller::class, 'index']);

    $result = app(Generator::class)->generate(Scramble::getGeneratorConfig(Scramble::DEFAULT_API));

    expect($result->proNudge()->message())->toBeNull();
});

it('prints no Scramble PRO message after export', function () {
    Scramble::routes(fn (Route $r) => str_starts_with($r->uri, 'api/pro-nudge'));

    RouteFacade::get('api/pro-nudge/data-return', [ProNudge_DataReturn_Controller::class, 'index']);
    RouteFacade::post('api/pro-nudge/data-request', [ProNudge_DataRequest_Controller::class, 'store']);
    RouteFacade::get('api/pro-nudge/query-builder', [ProNudge_QueryBuilder_Controller::class, 'index']);

    File::shouldReceive('put')->once();

    artisan(ExportDocumentation::class)
        ->expectsOutputToContain('OpenAPI document exported to api.json.')
        ->doesntExpectOutputToContain('Scramble PRO')
        ->assertOk();
});

it('prints diagnostics and no Scramble PRO message when analyzing documentation', function () {
    Scramble::routes(fn (Route $r) => str_starts_with($r->uri, 'api/pro-nudge'));
    Scramble::configure()->withDocumentTransformers(function (OpenApi $_, OpenApiContext $context) {
        $context->diagnostics->report(new GenericDiagnostic(DiagnosticSeverity::Warning, 'Test diagnostic warning'));
    });

    RouteFacade::get('api/pro-nudge/query-builder', [ProNudge_QueryBuilder_Controller::class, 'index']);

    artisan(AnalyzeDocumentation::class)
        ->expectsOutputToContain('Test diagnostic warning')
        ->doesntExpectOutputToContain('Scramble PRO')
        ->assertOk();
});

class ProNudge_DataReturn_Controller
{
    public function index(): ProNudge_SampleData
    {
        return new ProNudge_SampleData;
    }
}

class ProNudge_DataRequest_Controller
{
    public function store(ProNudge_SampleData $data): array
    {
        return [];
    }
}

class ProNudge_QueryBuilder_Controller
{
    public function index()
    {
        return \Spatie\QueryBuilder\QueryBuilder::for(ProNudge_SampleModel::class)
            ->allowedFilters('name')
            ->get();
    }
}

class ProNudge_Plain_Controller
{
    public function index(): array
    {
        return [];
    }

    public function store(): array
    {
        return [];
    }
}

class ProNudge_SampleData extends \Spatie\LaravelData\Data {}

class ProNudge_SampleModel extends \Illuminate\Database\Eloquent\Model {}
