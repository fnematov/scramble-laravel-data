<?php

use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;

it('builds an object schema from its properties and required keys', function () {
    $object = ObjectType::make(['id' => new IntegerType, 'name' => new StringType], ['id']);

    expect($object->toArray())->toBe([
        'type' => 'object',
        'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string']],
        'required' => ['id'],
    ]);
});

it('builds a JSON response from a status, a description and a body type', function () {
    $response = Response::json(422, 'Validation failed', ObjectType::make(['message' => new StringType], ['message']));

    expect($response->code)->toBe(422)
        ->and($response->toArray())->toBe([
            'description' => 'Validation failed',
            'content' => [
                'application/json' => [
                    'schema' => [
                        'type' => 'object',
                        'properties' => ['message' => ['type' => 'string']],
                        'required' => ['message'],
                    ],
                ],
            ],
        ]);
});

it('returns the schema it builds', function () {
    expect(Schema::fromType(new StringType))->toBeInstanceOf(Schema::class);
});
