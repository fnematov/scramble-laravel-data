<?php

use Fnematov\ScrambleLaravelData\Tests\LaravelData\Fixtures\DocTypes\InheritedParentData;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

require_once __DIR__.'/Fixtures/DocTypesFixtures.php';

function optionalAndInheritedDocsTestSpec(string $action): array
{
    return json_decode(json_encode(generateForRoute(fn () => RouteFacade::get("api/opt/{$action}", [OptionalAndInheritedDocsTest_Controller::class, $action]))), true);
}

it('documents Data::optional() as the Data or null', function () {
    $schema = optionalAndInheritedDocsTestSpec('optional')['paths']['/opt/optional']['get']['responses'][200]['content']['application/json']['schema'];

    $members = array_map('json_encode', $schema['anyOf']);
    sort($members);

    expect($members)->toBe(['{"$ref":"#\/components\/schemas\/OptionalAndInheritedDocsTest_ParentData"}', '{"type":"null"}']);
});

it('types an inherited property from the parent class docblock', function () {
    $properties = optionalAndInheritedDocsTestSpec('child')['components']['schemas']['OptionalAndInheritedDocsTest_ChildData']['properties'];

    expect($properties['tags'])->toBe(['type' => 'array', 'description' => 'Tag ids.', 'default' => [], 'items' => ['type' => 'integer']])
        ->and($properties['label'])->toBe(['type' => 'string', 'default' => '']);
});

it('resolves an inherited property docblock against the parent file imports', function () {
    $properties = optionalAndInheritedDocsTestSpec('foreignChild')['components']['schemas']['OptionalAndInheritedDocsTest_ForeignChildData']['properties'];

    expect($properties['leaves']['items'])->toBe(['$ref' => '#/components/schemas/LeafData']);
});

class OptionalAndInheritedDocsTest_ParentData extends Data
{
    /**
     * Tag ids.
     *
     * @var list<int>
     */
    public array $tags = [];
}

class OptionalAndInheritedDocsTest_ChildData extends OptionalAndInheritedDocsTest_ParentData
{
    public string $label = '';
}

class OptionalAndInheritedDocsTest_ForeignChildData extends InheritedParentData
{
    public int $id = 0;
}

class OptionalAndInheritedDocsTest_Controller
{
    public function foreignChild(): OptionalAndInheritedDocsTest_ForeignChildData
    {
        return new OptionalAndInheritedDocsTest_ForeignChildData;
    }

    public function optional(?array $payload)
    {
        return OptionalAndInheritedDocsTest_ParentData::optional($payload);
    }

    public function child(): OptionalAndInheritedDocsTest_ChildData
    {
        return new OptionalAndInheritedDocsTest_ChildData;
    }
}
