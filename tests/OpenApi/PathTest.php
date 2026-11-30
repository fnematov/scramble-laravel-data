<?php

namespace Fnematov\ScrambleLaravelData\Tests\OpenApi;

use Fnematov\ScrambleLaravelData\OpenApiVersion;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Path;
use Fnematov\ScrambleLaravelData\Support\Generator\Server;

it('serializes additional operations for the target version', function (OpenApiVersion $version, array $expected) {
    $path = Path::make('files/{id}')
        ->addOperation(Operation::make('get')->summary('Read file'))
        ->addAdditionalOperation(
            'COPY',
            Operation::make('COPY')
                ->summary('Copy file')
                ->servers([Server::make('https://api.example.com')->setName('production')])
        );

    expect(serializeAsVersion($path, $version))->toBe($expected);
})->with([
    [
        OpenApiVersion::V3_1,
        ['get' => ['summary' => 'Read file']],
    ],
    [
        OpenApiVersion::V3_2,
        [
            'get' => ['summary' => 'Read file'],
            'additionalOperations' => [
                'COPY' => [
                    'summary' => 'Copy file',
                    'servers' => [[
                        'url' => 'https://api.example.com',
                        'name' => 'production',
                    ]],
                ],
            ],
        ],
    ],
]);
