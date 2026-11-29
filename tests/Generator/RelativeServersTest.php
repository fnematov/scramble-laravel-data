<?php

use Fnematov\ScrambleLaravelData\Generator;
use Fnematov\ScrambleLaravelData\Scramble;
use Illuminate\Support\Facades\Route as RouteFacade;

beforeEach(function () {
    Scramble::ignoreDefaultRoutes();

    RouteFacade::get('api/v1/ping', [RelativeServersTest_Controller::class, 'ping']);
});

it('writes the default server as a path when servers_relative is on', function () {
    Scramble::registerApi('relative', ['api_path' => 'api/v1', 'servers_relative' => true]);

    $doc = app(Generator::class)(Scramble::getGeneratorConfig('relative'));

    expect($doc['servers'])->toBe([['url' => '/api/v1']])
        ->and(array_keys($doc['paths']))->toBe(['/ping']);
});

it('keeps a configured absolute server and makes a configured relative one a path', function () {
    Scramble::registerApi('relative', [
        'api_path' => 'api/v1',
        'servers_relative' => true,
        'servers' => ['Here' => 'api/v1', 'Live' => 'https://example.com/api/v1'],
    ]);

    $doc = app(Generator::class)(Scramble::getGeneratorConfig('relative'));

    expect(array_column($doc['servers'], 'url'))->toBe(['/api/v1', 'https://example.com/api/v1']);
});

it('keeps absolute server urls by default', function () {
    Scramble::registerApi('absolute', ['api_path' => 'api/v1']);

    $doc = app(Generator::class)(Scramble::getGeneratorConfig('absolute'));

    expect($doc['servers'][0]['url'])->toBe('http://localhost/api/v1');
});

class RelativeServersTest_Controller
{
    public function ping(): array
    {
        return ['ok' => true];
    }
}
