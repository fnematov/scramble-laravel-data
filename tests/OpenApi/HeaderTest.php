<?php

namespace Fnematov\ScrambleLaravelData\Tests\OpenApi;

use Fnematov\ScrambleLaravelData\OpenApiVersion;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\Header;
use Fnematov\ScrambleLaravelData\Support\Generator\MediaType;

it('serializes header content with a media type reference for the target version', function (OpenApiVersion $version, array $expected) {
    $reference = (new Components)->addMediaType('Metadata', (new MediaType)->setExample(['revision' => 1]));
    $header = (new Header)->addContent('application/json', $reference);

    expect(serializeAsVersion($header, $version))->toBe($expected);
})->with([
    [OpenApiVersion::V3_1, [
        'content' => ['application/json' => ['example' => ['revision' => 1]]],
    ]],
    [OpenApiVersion::V3_2, [
        'content' => ['application/json' => ['$ref' => '#/components/mediaTypes/Metadata']],
    ]],
]);
