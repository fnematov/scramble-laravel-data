<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;

/**
 * @param  array<string, mixed>|string  $baseline
 * @param  array<string, mixed>|string  $current
 * @return array{exit: int, removed: list<string>, agreed: list<string>, unmatched: list<string>, changed: list<string>, output: string}
 */
function scrambleDiff(array|string $baseline, array|string $current, ?string $agreed = null, ?string $agreedOnBase = null): array
{
    $directory = sys_get_temp_dir().'/scramble-diff-'.bin2hex(random_bytes(6));
    mkdir($directory, 0777, true);

    try {
        foreach (['baseline' => $baseline, 'current' => $current] as $name => $document) {
            file_put_contents(
                $directory.'/'.$name.'.json',
                is_string($document) ? $document : (string) json_encode($document, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
            );
        }

        $arguments = ['base' => $directory.'/baseline.json', 'current' => $directory.'/current.json'];

        if ($agreed !== null) {
            file_put_contents($directory.'/agreed.txt', $agreed);
            file_put_contents($directory.'/agreed.base.txt', $agreedOnBase ?? '');
            $arguments['--agreed'] = $directory.'/agreed.txt';
            $arguments['--agreed-base'] = $directory.'/agreed.base.txt';
        }

        $exit = Artisan::call('scramble:diff', $arguments);
        $output = Artisan::output();
        $lines = explode("\n", $output);
        $prefixed = static fn (string $prefix): array => array_values(array_map(
            static fn (string $line): string => substr($line, strlen($prefix)),
            array_filter($lines, static fn (string $line): bool => str_starts_with($line, $prefix)),
        ));

        return [
            'exit' => $exit,
            'removed' => $prefixed('removed '),
            'agreed' => $prefixed('agreed '),
            'unmatched' => $prefixed('unmatched '),
            'changed' => $prefixed('changed '),
            'output' => $output,
        ];
    } finally {
        (new Filesystem)->deleteDirectory($directory);
    }
}

/**
 * @return array<string, mixed>
 */
function scrambleDiffDocument(?Closure $change = null): array
{
    $json = ['application/json' => ['schema' => ['$ref' => '#/components/schemas/StaffData']]];

    $document = [
        'openapi' => '3.1.0',
        'info' => ['title' => 'API', 'version' => '0.0.1'],
        'paths' => [
            '/api/v1/staff' => [
                'get' => [
                    'summary' => 'List staff',
                    'description' => 'Every staff member the actor may see.',
                    'parameters' => [
                        ['in' => 'query', 'name' => 'filter[status]', 'schema' => ['type' => 'string']],
                        ['in' => 'query', 'name' => 'page', 'required' => true, 'schema' => ['type' => 'integer']],
                    ],
                    'responses' => [
                        '200' => [
                            'description' => 'The page.',
                            'headers' => ['X-Request-Id' => ['required' => true, 'schema' => ['type' => 'string']]],
                            'content' => $json,
                        ],
                        '403' => ['$ref' => '#/components/responses/forbidden'],
                    ],
                ],
                'post' => [
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/StaffStoreData']]]],
                    'responses' => ['201' => ['description' => 'Created.']],
                ],
                'patch' => [
                    'requestBody' => ['content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'properties' => ['name' => ['type' => 'string']],
                        'required' => ['name'],
                    ]]]],
                    'responses' => ['200' => ['description' => 'Updated.']],
                ],
            ],
        ],
        'components' => [
            'schemas' => [
                'ErrorCode' => [
                    'type' => 'string',
                    'description' => 'Every failure code.',
                    'enum' => ['forbidden', 'not_found', 'stale_update'],
                ],
                'StaffData' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => ['type' => 'integer'],
                        'name' => ['type' => 'string', 'example' => 'Ali'],
                        'description' => ['type' => ['string', 'null']],
                        'type' => ['type' => 'string'],
                        'hired_at' => ['type' => 'string', 'format' => 'date-time'],
                        'salary' => ['$ref' => '#/components/schemas/MoneyData'],
                    ],
                    'required' => ['id', 'name'],
                ],
                'StaffStoreData' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string'],
                        'salary' => ['$ref' => '#/components/schemas/MoneyData'],
                        'address' => ['$ref' => '#/components/schemas/AddressData'],
                    ],
                    'required' => ['name', 'salary'],
                ],
                'AddressData' => [
                    'type' => 'object',
                    'properties' => ['city' => ['type' => 'string']],
                    'required' => ['city'],
                ],
                'MoneyData' => [
                    'type' => 'object',
                    'properties' => ['amount' => ['type' => 'integer']],
                    'required' => ['amount'],
                ],
                'OrphanData' => [
                    'type' => 'object',
                    'properties' => ['code' => ['type' => 'string']],
                    'required' => ['code'],
                ],
            ],
            'responses' => [
                'forbidden' => ['description' => 'No permission.'],
            ],
        ],
    ];

    return $change ? $change($document) : $document;
}

it('finds nothing removed when the contract only grows, loosens a request or rewords its prose', function (Closure $change) {
    $result = scrambleDiff(scrambleDiffDocument(), scrambleDiffDocument($change));

    expect($result['removed'])->toBe([])
        ->and($result['exit'])->toBe(0);
})->with([
    'the same document' => [fn (array $d) => $d],
    'a reworded description' => [function (array $d) {
        $d['paths']['/api/v1/staff']['get']['description'] = 'Staff the actor can see, page by page.';
        $d['components']['schemas']['ErrorCode']['description'] = 'Codes the client branches on.';

        return $d;
    }],
    'a dropped description and summary' => [function (array $d) {
        unset($d['paths']['/api/v1/staff']['get']['description'], $d['paths']['/api/v1/staff']['get']['summary']);

        return $d;
    }],
    'a dropped example' => [function (array $d) {
        unset($d['components']['schemas']['StaffData']['properties']['name']['example']);

        return $d;
    }],
    'a reordered enum and parameter list' => [function (array $d) {
        $d['components']['schemas']['ErrorCode']['enum'] = ['stale_update', 'forbidden', 'not_found'];
        $d['paths']['/api/v1/staff']['get']['parameters'] = array_reverse($d['paths']['/api/v1/staff']['get']['parameters']);

        return $d;
    }],
    'an added route, field, enum value and parameter' => [function (array $d) {
        $d['paths']['/api/v1/roles'] = ['get' => ['responses' => ['200' => ['description' => 'Roles.']]]];
        $d['components']['schemas']['StaffData']['properties']['email'] = ['type' => 'string'];
        $d['components']['schemas']['ErrorCode']['enum'][] = 'account_locked';
        array_unshift($d['paths']['/api/v1/staff']['get']['parameters'], ['in' => 'query', 'name' => 'q', 'schema' => ['type' => 'string']]);

        return $d;
    }],
    'a request body field made optional' => [function (array $d) {
        $d['components']['schemas']['StaffStoreData']['required'] = ['salary'];

        return $d;
    }],
    'an inline request body field made optional' => [function (array $d) {
        unset($d['paths']['/api/v1/staff']['patch']['requestBody']['content']['application/json']['schema']['required']);

        return $d;
    }],
    'a field made optional in a schema only requests reach' => [function (array $d) {
        $d['components']['schemas']['AddressData']['required'] = [];

        return $d;
    }],
    'a query parameter no longer required' => [function (array $d) {
        unset($d['paths']['/api/v1/staff']['get']['parameters'][1]['required']);

        return $d;
    }],
    'a request body no longer required' => [function (array $d) {
        unset($d['paths']['/api/v1/staff']['post']['requestBody']['required']);

        return $d;
    }],
]);

it('names the outermost path the contract lost and fails', function (Closure $change, array $removed) {
    $result = scrambleDiff(scrambleDiffDocument(), scrambleDiffDocument($change));

    expect($result['removed'])->toBe($removed)
        ->and($result['changed'])->toBe([])
        ->and($result['exit'])->toBe(1);
})->with([
    'a removed route' => [function (array $d) {
        unset($d['paths']['/api/v1/staff']);

        return $d;
    }, ['paths."/api/v1/staff"']],
    'a removed method' => [function (array $d) {
        unset($d['paths']['/api/v1/staff']['post']);

        return $d;
    }, ['paths."/api/v1/staff".post']],
    'a removed enum value and response component' => [function (array $d) {
        $d['components']['schemas']['ErrorCode']['enum'] = ['forbidden', 'not_found'];
        unset($d['components']['responses']['forbidden']);

        return $d;
    }, ['components.schemas.ErrorCode.enum[="stale_update"]', 'components.responses.forbidden']],
    'a removed field called description' => [function (array $d) {
        unset($d['components']['schemas']['StaffData']['properties']['description']);

        return $d;
    }, ['components.schemas.StaffData.properties.description']],
    'a response field no longer required' => [function (array $d) {
        $d['components']['schemas']['StaffData']['required'] = ['id'];

        return $d;
    }, ['components.schemas.StaffData.required[="name"]']],
    'a field made optional in a schema requests and responses share' => [function (array $d) {
        $d['components']['schemas']['MoneyData']['required'] = [];

        return $d;
    }, ['components.schemas.MoneyData.required[="amount"]']],
    'a response header no longer required' => [function (array $d) {
        unset($d['paths']['/api/v1/staff']['get']['responses']['200']['headers']['X-Request-Id']['required']);

        return $d;
    }, ['paths."/api/v1/staff".get.responses.200.headers.X-Request-Id.required']],
    'a field made optional in a schema nothing references' => [function (array $d) {
        unset($d['components']['schemas']['OrphanData']['required']);

        return $d;
    }, ['components.schemas.OrphanData.required']],
    'a removed field called type' => [function (array $d) {
        unset($d['components']['schemas']['StaffData']['properties']['type']);

        return $d;
    }, ['components.schemas.StaffData.properties.type']],
    'a filter swapped for another at the same position' => [function (array $d) {
        $d['paths']['/api/v1/staff']['get']['parameters'][0]['name'] = 'filter[role]';

        return $d;
    }, ['paths."/api/v1/staff".get.parameters[in="query",name="filter[status]"]']],
]);

it('names a changed type or format as a warning, never a removal', function (Closure $change, array $changed) {
    $result = scrambleDiff(scrambleDiffDocument(), scrambleDiffDocument($change));

    expect($result['changed'])->toBe($changed)
        ->and($result['removed'])->toBe([])
        ->and($result['exit'])->toBe(0);
})->with([
    'integer to string' => [function (array $d) {
        $d['components']['schemas']['StaffData']['properties']['id']['type'] = 'string';

        return $d;
    }, ['components.schemas.StaffData.properties.id.type: "integer" → "string"']],
    'a dropped format' => [function (array $d) {
        unset($d['components']['schemas']['StaffData']['properties']['hired_at']['format']);

        return $d;
    }, ['components.schemas.StaffData.properties.hired_at.format: "date-time" → (none)']],
    'no longer nullable' => [function (array $d) {
        $d['components']['schemas']['StaffData']['properties']['description']['type'] = ['string'];

        return $d;
    }, ['components.schemas.StaffData.properties.description.type: ["null","string"] → ["string"]']],
    'a reordered type list' => [function (array $d) {
        $d['components']['schemas']['StaffData']['properties']['description']['type'] = ['null', 'string'];

        return $d;
    }, []],
    'a format added to an existing field' => [function (array $d) {
        $d['components']['schemas']['StaffData']['properties']['id']['format'] = 'int64';

        return $d;
    }, ['components.schemas.StaffData.properties.id.format: (none) → "int64"']],
]);

it('subtracts only a removal a line this change adds to the agreed list names', function (string $agreed, string $onBase, array $removed, array $accepted, array $unmatched) {
    $current = scrambleDiffDocument(function (array $d) {
        unset($d['paths']['/api/v1/staff']['post'], $d['components']['schemas']['StaffData']['properties']['description']);

        return $d;
    });
    $result = scrambleDiff(scrambleDiffDocument(), $current, $agreed, $onBase);

    expect($result['removed'])->toBe($removed)
        ->and($result['agreed'])->toBe($accepted)
        ->and($result['unmatched'])->toBe($unmatched)
        ->and($result['exit'])->toBe($removed === [] ? 0 : 1);
})->with([
    'both removals agreed' => [
        "# agreed removals\n\npaths.\"/api/v1/staff\".post | API-501 | PUT replaces it\ncomponents.schemas.StaffData.properties.description | #77 | the field moved to notes\n",
        "# agreed removals\n",
        [],
        [
            'paths."/api/v1/staff".post — API-501: PUT replaces it',
            'components.schemas.StaffData.properties.description — #77: the field moved to notes',
        ],
        [],
    ],
    'a route agreed covers its methods' => [
        "paths.\"/api/v1/staff\" | API-501 | the staff screen moves\n",
        '',
        ['components.schemas.StaffData.properties.description'],
        ['paths."/api/v1/staff".post — API-501: the staff screen moves'],
        [],
    ],
    'lines already on the base waive nothing' => [
        "paths.\"/api/v1/staff\".post | API-501 | PUT replaces it\n",
        "paths.\"/api/v1/staff\".post | API-501 | PUT replaces it\n",
        ['paths."/api/v1/staff".post', 'components.schemas.StaffData.properties.description'],
        [],
        [],
    ],
    'an added line that matches no removal' => [
        "paths.\"/api/v1/roles\" | API-503 | never shipped\n",
        '',
        ['paths."/api/v1/staff".post', 'components.schemas.StaffData.properties.description'],
        [],
        ['paths."/api/v1/roles" — API-503: never shipped'],
    ],
]);

it('refuses a document or an agreed line it cannot honour', function (string $baseline, string $current, ?string $agreed, string $message) {
    config()->set('scramble.diff.append_only_paths', ['components.schemas.ErrorCode']);

    $result = scrambleDiff($baseline, $current, $agreed);

    expect($result['exit'])->toBe(2)
        ->and($result['removed'])->toBe([])
        ->and($result['output'])->toContain($message);
})->with([
    'baseline not JSON' => ['{"openapi": ', '{}', null, 'not a JSON object'],
    'baseline not an object' => ['[1, 2]', '{}', null, 'not a JSON object'],
    'an agreed line without a ticket' => ['{}', '{}', "paths.\"/api/v1/staff\" | the screen moved\n", 'line 1 is not `<path> | <ticket> | <reason>`'],
    'an agreed line with a spaced ticket' => ['{}', '{}', "paths.\"/api/v1/staff\" | api 501 | the screen moved\n", 'line 1 is not `<path> | <ticket> | <reason>`'],
    'an agreed path the diff never prints' => ['{}', '{}', "# header\npaths.\"/api/v1/staff | API-501 | moved\n", 'line 2 names `paths."/api/v1/staff`, which is not a path the diff prints'],
    'an agreed line above a route' => ['{}', '{}', "paths | API-501 | every route goes\n", 'line 1 names `paths`, above paths.<route> or components.<kind>.<Name>'],
    'an agreed line outside paths and components' => ['{}', '{}', "info.version | API-501 | not a contract\n", 'line 1 names `info.version`, above paths.<route> or components.<kind>.<Name>'],
    'a path under an append-only one' => ['{}', '{}', "components.schemas.\"ErrorCode\".enum[=\"not_found\"] | API-501 | gone\n", 'is append-only'],
]);

it('lets an agreed line name an error code when no path is append-only', function () {
    $current = scrambleDiffDocument(function (array $d) {
        $d['components']['schemas']['ErrorCode']['enum'] = ['forbidden', 'not_found'];

        return $d;
    });

    $result = scrambleDiff(scrambleDiffDocument(), $current, "components.schemas.ErrorCode.enum[=\"stale_update\"] | API-9 | retired\n");

    expect($result['exit'])->toBe(0)
        ->and($result['agreed'])->toBe(['components.schemas.ErrorCode.enum[="stale_update"] — API-9: retired']);
});

function scrambleDiffDocumentWithCodes(): array
{
    return scrambleDiffDocument(function (array $d) {
        $d['components']['responses']['forbidden']['x-error-codes'] = ['forbidden'];

        return $d;
    });
}

it('reads a referenced response and its inline replacement at a shared status as the same response', function () {
    $current = scrambleDiffDocumentWithCodes();
    $current['paths']['/api/v1/staff']['get']['responses']['403'] = [
        'description' => '`forbidden` or `two_factor_required`',
        'x-error-codes' => ['forbidden', 'two_factor_required'],
    ];

    $result = scrambleDiff(scrambleDiffDocument(), $current);

    expect($result['removed'])->toBe([])
        ->and($result['exit'])->toBe(0);
});

it('names a code a merged response no longer lists', function () {
    $current = scrambleDiffDocumentWithCodes();
    $current['paths']['/api/v1/staff']['get']['responses']['403'] = [
        'description' => '`two_factor_required`',
        'x-error-codes' => ['two_factor_required'],
    ];

    $result = scrambleDiff(scrambleDiffDocumentWithCodes(), $current);

    expect($result['removed'])->toBe(['paths."/api/v1/staff".get.responses.403.x-error-codes[="forbidden"]'])
        ->and($result['exit'])->toBe(1);
});

it('reads a configured extension as prose', function () {
    config()->set('scramble.diff.prose_extensions', ['x-endpoint-doc']);
    $baseline = scrambleDiffDocument(function (array $d) {
        $d['paths']['/api/v1/staff']['get']['x-endpoint-doc'] = ['route' => 'staff.index', 'after' => [['route' => 'staff.show']]];
        $d['components']['schemas']['StaffData']['properties']['x-endpoint-doc'] = ['type' => 'string'];

        return $d;
    });
    $current = scrambleDiffDocument(function (array $d) {
        $d['components']['schemas']['StaffData']['properties']['x-endpoint-doc'] = ['type' => 'string'];

        return $d;
    });

    $result = scrambleDiff($baseline, $current);

    expect($result['removed'])->toBe([])
        ->and($result['exit'])->toBe(0)
        ->and(scrambleDiff($baseline, scrambleDiffDocument())['removed'])->toBe(['components.schemas.StaffData.properties.x-endpoint-doc']);
});

it('refuses an agreed ticket the configured pattern does not match', function () {
    config()->set('scramble.diff.ticket_pattern', '/^[A-Z][A-Z0-9]*-\d+$/');

    $result = scrambleDiff('{}', '{}', "paths.\"/api/v1/staff\" | later | the screen moved\n");

    expect($result['exit'])->toBe(2)
        ->and($result['output'])->toContain('line 1 is not `<path> | <ticket> | <reason>`');
});
