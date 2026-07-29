<?php

namespace Fnematov\ScrambleLaravelData\Tests\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Attributes\SchemaName;
use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\ArrayableToSchema;
use Illuminate\Contracts\Support\Arrayable;

beforeEach(function () {
    $this->components = new Components;
    $this->context = new OpenApiContext((new OpenApi('3.1.0'))->setComponents($this->components), new GeneratorConfig);
    $this->transformer = new TypeTransformer(app(Infer::class), $this->context, [
        ArrayableToSchema::class,
    ]);
});

it('transforms arrayable to schema', function () {
    $schema = $this->transformer->transform(new ObjectType(Foo_ArrayableToSchemaTest::class));

    expect($schema->toArray())
        ->toBe(['$ref' => '#/components/schemas/Foo_ArrayableToSchemaTest'])
        ->and($this->components->getSchema('Foo_ArrayableToSchemaTest')->toArray())
        ->toBe([
            'type' => 'object',
            'properties' => [
                'id' => [
                    'type' => 'integer',
                    'const' => 42,
                ],
            ],
            'required' => ['id'],
        ]);
});
class Foo_ArrayableToSchemaTest implements Arrayable
{
    public function toArray()
    {
        return [
            'id' => 42,
        ];
    }
}

it('uses SchemaName attribute value in response description', function () {
    $infer = app(Infer::class);
    $transformer = new TypeTransformer($infer, $this->context, [
        ArrayableToSchema::class,
    ]);
    $extension = new ArrayableToSchema($infer, $transformer, $this->components, $this->context);

    $response = $extension->toResponse(new ObjectType(SchemaName_ArrayableToSchemaTest::class))->toArray();

    expect($response['description'])
        ->toBe('`CustomArrayable`')
        ->and($response['content']['application/json']['schema']['$ref'] ?? null)
        ->toBe('#/components/schemas/CustomArrayable');
});

#[SchemaName('CustomArrayable')]
class SchemaName_ArrayableToSchemaTest implements Arrayable
{
    public function toArray()
    {
        return [
            'id' => 1,
        ];
    }
}
