<?php

use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Relations\OperationAnchor;

it('opens an operation by the hash each renderer routes to', function (mixed $renderer, string $expected) {
    $operation = Operation::make('get')->setPath('api/companies/{company}')->setTags(['Company accounts_v2']);

    expect(OperationAnchor::for($renderer)->href('companies.show', $operation, '/companies/{company}'))->toBe($expected);
})->with([
    'elements' => ['elements', '#/operations/companies.show'],
    'fabric' => ['fabric', '#operations/companies.show'],
    'scalar' => ['scalar', '#tag/company-accounts-v2/GET/companies/%7Bcompany%7D'],
    'unknown' => ['custom', '#/operations/companies.show'],
    'none' => [null, '#/operations/companies.show'],
]);

it('opens an untagged operation at the root of Scalar navigation', function () {
    expect(OperationAnchor::for('scalar')->href('orders.index', Operation::make('post')->setPath('orders')))->toBe('#POST/orders');
});

it('links an operation from Markdown by the path each renderer routes to', function (mixed $renderer, string $expected) {
    $operation = Operation::make('get')->setPath('api/companies/{company}')->setTags(['Company accounts_v2']);

    expect(OperationAnchor::for($renderer)->markdownHref('companies.show', $operation, '/companies/{company}'))->toBe($expected);
})->with([
    'elements' => ['elements', '/operations/companies.show'],
    'fabric' => ['fabric', '#operations/companies.show'],
    'scalar' => ['scalar', '#tag/company-accounts-v2/GET/companies/%7Bcompany%7D'],
    'unknown' => ['custom', '/operations/companies.show'],
]);
