<?php

use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\Header;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Responses;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;

function sameStatusTestResponse(int $code, string $description, string $property): Response
{
    return Response::json($code, $description, ObjectType::make([$property => new StringType], [$property]));
}

it('merges two responses with the same status instead of keeping the last', function () {
    $responses = new Responses([
        sameStatusTestResponse(200, 'Ok', 'data'),
        sameStatusTestResponse(409, 'Stale update', 'version'),
        sameStatusTestResponse(409, 'Idempotency conflict', 'key'),
    ]);

    $serialized = $responses->toArray();

    expect(array_keys($serialized))->toBe([200, 409])
        ->and($serialized[409])->toBe([
            'description' => 'Stale update or Idempotency conflict',
            'content' => [
                'application/json' => [
                    'schema' => [
                        'oneOf' => [
                            ['type' => 'object', 'properties' => ['version' => ['type' => 'string']], 'required' => ['version']],
                            ['type' => 'object', 'properties' => ['key' => ['type' => 'string']], 'required' => ['key']],
                        ],
                    ],
                ],
            ],
        ]);
});

it('merges referenced responses with the same status and keeps the headers of each', function () {
    $components = new Components;
    $locked = sameStatusTestResponse(423, '`account_locked`', 'locked_until')
        ->addHeader('Retry-After', new Header(required: true, schema: Schema::fromType(new StringType)));
    $frozen = sameStatusTestResponse(423, '`account_frozen`', 'frozen_at');
    $components->add(new Reference('responses', 'account_locked', $components), $locked);
    $components->add(new Reference('responses', 'account_frozen', $components), $frozen);

    $serialized = (new Responses([
        new Reference('responses', 'account_locked', $components),
        new Reference('responses', 'account_frozen', $components),
    ]))->toArray();

    expect($serialized[423]['description'])->toBe('`account_locked` or `account_frozen`')
        ->and(array_keys($serialized[423]['headers']))->toBe(['Retry-After'])
        ->and($serialized[423]['content']['application/json']['schema']['oneOf'])->toHaveCount(2)
        ->and($serialized[423]['x-merged-responses'])->toBe(['#/components/responses/account_locked', '#/components/responses/account_frozen']);
});

it('keeps a single response, or identical ones, as they are', function () {
    $components = new Components;
    $components->add(new Reference('responses', 'forbidden', $components), sameStatusTestResponse(403, 'Forbidden', 'message'));

    $serialized = (new Responses([
        new Reference('responses', 'forbidden', $components),
        new Reference('responses', 'forbidden', $components),
        sameStatusTestResponse(200, 'Ok', 'data'),
        sameStatusTestResponse(200, 'Ok', 'data'),
    ]))->toArray();

    expect($serialized[403])->toBe(['$ref' => '#/components/responses/forbidden'])
        ->and($serialized[200]['description'])->toBe('Ok')
        ->and($serialized[200]['content']['application/json']['schema'])->not->toHaveKey('oneOf');
});

it('lists a schema both responses share once', function () {
    $serialized = (new Responses([
        sameStatusTestResponse(422, 'Validation failed', 'message'),
        sameStatusTestResponse(422, 'Invalid filter', 'message'),
    ]))->toArray();

    expect($serialized[422]['description'])->toBe('Validation failed or Invalid filter')
        ->and($serialized[422]['content']['application/json']['schema'])
        ->toBe(['type' => 'object', 'properties' => ['message' => ['type' => 'string']], 'required' => ['message']]);
});

it('merges the extensions of responses that share a status', function () {
    $components = new Components;
    $stale = sameStatusTestResponse(409, '`stale_update`', 'version');
    $stale->setExtensionProperty('error-codes', ['stale_update']);
    $stale->setExtensionProperty('owner', 'kernel');
    $conflict = sameStatusTestResponse(409, '`idempotency_conflict`', 'key');
    $conflict->setExtensionProperty('error-codes', ['idempotency_conflict', 'stale_update']);
    $conflict->setExtensionProperty('owner', 'other');
    $conflict->setExtensionProperty('meta', ['retry' => false]);
    $components->add(new Reference('responses', 'stale_update', $components), $stale);
    $components->add(new Reference('responses', 'idempotency_conflict', $components), $conflict);

    $serialized = (new Responses([
        new Reference('responses', 'stale_update', $components),
        new Reference('responses', 'idempotency_conflict', $components),
    ]))->toArray();

    expect($serialized[409]['x-error-codes'])->toBe(['stale_update', 'idempotency_conflict'])
        ->and($serialized[409]['x-owner'])->toBe('kernel')
        ->and($serialized[409]['x-meta'])->toBe(['retry' => false])
        ->and($serialized[409]['x-merged-responses'])->toBe(['#/components/responses/stale_update', '#/components/responses/idempotency_conflict']);
});
