<?php

use Fnematov\ScrambleLaravelData\Tests\Files\SamplePostModel;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

require_once __DIR__.'/ProNudge/stubs/QueryBuilder.php';
require_once __DIR__.'/ProNudge/stubs/QueryBuilderExceptions.php';

function queryBuilderParametersTestParameters(): array
{
    $openApi = generateForRoute(fn () => RouteFacade::get('api/posts', [QueryBuilderParametersTest_Controller::class, 'index']));

    return collect($openApi['paths']['/posts']['get']['parameters'] ?? [])->keyBy('name')->all();
}

it('documents each allowed filter as a filter[] parameter', function () {
    $parameters = queryBuilderParametersTestParameters();

    expect($parameters['filter[title]'])->toEqual([
        'name' => 'filter[title]',
        'in' => 'query',
        'description' => 'Partial match on `title`.',
        'schema' => ['type' => 'string'],
    ])
        ->and($parameters['filter[id]']['description'])->toBe('Exact match on `id`.')
        ->and($parameters['filter[published]']['description'])->toBe('The `published` scope.');
});

it('documents the allowed sorts, ascending and descending', function () {
    expect(queryBuilderParametersTestParameters()['sort'])->toEqual([
        'name' => 'sort',
        'in' => 'query',
        'description' => 'Comma-separated sort fields; prefix a field with `-` to sort descending.',
        'schema' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['title', '-title', 'created_at', '-created_at', 'popular', '-popular']]],
        'style' => 'form',
        'explode' => false,
    ]);
});

it('documents the allowed includes and fields', function () {
    $parameters = queryBuilderParametersTestParameters();

    expect($parameters['include']['schema'])->toBe(['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['user', 'comments']]])
        ->and($parameters['fields[posts]']['schema'])->toBe(['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['id', 'title']]])
        ->and($parameters['fields[user]']['schema'])->toBe(['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['name']]]);
});

it('documents the 400 Query Builder answers for a filter, sort, include or field it does not allow', function () {
    $responses = generateForRoute(fn () => RouteFacade::get('api/posts', [QueryBuilderParametersTest_Controller::class, 'index']))['paths']['/posts']['get']['responses'];

    expect($responses)->toHaveKey(400)
        ->and($responses[400]['content']['application/json']['schema']['properties'])->toHaveKey('message');
});

it('documents no 400 for a Query Builder that allows nothing', function () {
    $responses = generateForRoute(fn () => RouteFacade::get('api/posts', [QueryBuilderParametersTest_Controller::class, 'plain']))['paths']['/posts']['get']['responses'];

    expect($responses)->not->toHaveKey(400);
});

class QueryBuilderParametersTest_Controller
{
    public function index()
    {
        return QueryBuilder::for(SamplePostModel::class)
            ->allowedFilters('title', AllowedFilter::exact('id'), AllowedFilter::scope('published'))
            ->allowedSorts(['title', '-created_at', AllowedSort::custom('popular', null)])
            ->allowedIncludes('user', 'comments')
            ->allowedFields(['id', 'title', 'user.name'])
            ->get();
    }

    public function plain()
    {
        return QueryBuilder::for(SamplePostModel::class)->get();
    }
}
