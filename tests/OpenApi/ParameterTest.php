<?php

namespace Fnematov\ScrambleLaravelData\Tests\OpenApi;

use Fnematov\ScrambleLaravelData\OpenApiVersion;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\MediaType;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;

it('serializes parameter content with a media type reference for the target version', function (OpenApiVersion $version, array $expected) {
    $reference = (new Components)->addMediaType('Filter', (new MediaType)->setExample(['active' => true]));
    $parameter = (new Parameter('filter', 'query'))->addContent('application/json', $reference);

    expect(serializeAsVersion($parameter, $version))->toBe($expected);
})->with([
    [OpenApiVersion::V3_1, [
        'name' => 'filter',
        'in' => 'query',
        'content' => ['application/json' => ['example' => ['active' => true]]],
    ]],
    [OpenApiVersion::V3_2, [
        'name' => 'filter',
        'in' => 'query',
        'content' => ['application/json' => ['$ref' => '#/components/mediaTypes/Filter']],
    ]],
]);
