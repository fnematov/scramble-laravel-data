<?php

use Fnematov\ScrambleLaravelData\Tests\LaravelData\Fixtures\DocTypes\Colour;
use Fnematov\ScrambleLaravelData\Tests\LaravelData\Fixtures\DocTypes\LeafData as Leaf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

require_once __DIR__.'/Fixtures/DocTypesFixtures.php';

function docTypesTestProperties(): array
{
    return generateForRoute(fn () => RouteFacade::get('api/doc-types', [DocTypesTest_Controller::class, 'show']))['components']['schemas']['DocTypesTest_Data']['properties'];
}

it('reads nested shapes and generic members of a shape from the phpdoc AST', function () {
    expect(docTypesTestProperties()['nested'])->toBe([
        'type' => 'object',
        'properties' => [
            'a' => ['type' => 'integer'],
            'b' => ['type' => 'object', 'properties' => ['c' => ['type' => 'string']], 'required' => ['c']],
            'tags' => ['type' => 'array', 'items' => ['type' => 'string']],
            'leaf' => ['$ref' => '#/components/schemas/LeafData'],
            'colour' => ['anyOf' => [['$ref' => '#/components/schemas/Colour'], ['type' => 'null']]],
        ],
        'required' => ['a', 'b', 'tags', 'leaf'],
    ]);
});

it('resolves aliased and group-imported class names', function () {
    $properties = docTypesTestProperties();

    expect($properties['aliased'])->toBe(['type' => 'array', 'items' => ['$ref' => '#/components/schemas/LeafData']])
        ->and($properties['aliasedBrackets'])->toBe(['type' => 'array', 'items' => ['$ref' => '#/components/schemas/LeafData']])
        ->and($properties['colours'])->toBe(['type' => 'array', 'items' => ['$ref' => '#/components/schemas/Colour']]);
});

it('reads nested lists, scalar unions and collections from the phpdoc AST', function () {
    $properties = docTypesTestProperties();

    expect($properties['matrix'])->toBe([
        'type' => 'array',
        'items' => ['type' => 'array', 'items' => ['type' => 'integer']],
    ])->and($properties['mixedScalars'])->toBe([
        'type' => 'array',
        'items' => ['type' => ['string', 'integer']],
    ])->and($properties['rows'])->toBe([
        'type' => 'array',
        'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']],
    ])->and($properties['shapes'])->toBe([
        'type' => 'array',
        'items' => ['type' => 'object', 'properties' => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer']]], 'required' => ['ids']],
    ]);
});

class DocTypesTest_Data extends Data
{
    public function __construct(
        /** @var array{a: int, b: array{c: string}, tags: list<string>, leaf: Leaf, colour?: Colour|null} */
        public array $nested,
        /** @var array<int, Leaf> */
        public array $aliased,
        /** @var Leaf[] */
        public array $aliasedBrackets,
        /** @var Colour[] */
        public array $colours,
        /** @var list<list<int>> */
        public array $matrix,
        /** @var array<int, string|int> */
        public array $mixedScalars,
        /** @var array<int, array{id: int}> */
        public array $rows,
        /** @var Collection<int, array{ids: list<int>}> */
        public Collection $shapes,
    ) {}
}

class DocTypesTest_Controller
{
    public function show(): DocTypesTest_Data
    {
        return new DocTypesTest_Data([], [], [], [], [], [], [], collect());
    }
}
