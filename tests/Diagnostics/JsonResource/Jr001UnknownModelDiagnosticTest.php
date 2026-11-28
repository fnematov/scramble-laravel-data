<?php

use Fnematov\ScrambleLaravelData\Diagnostics\ClassContext;
use Fnematov\ScrambleLaravelData\Diagnostics\JsonResource\Jr001UnknownModelDiagnostic;
use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\JsonResourceTypeToSchema;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

it('reports JR001 when the underlying model type cannot be inferred', function () {
    [$context, $extension] = jsonResourceDiagnosticFixture();

    $extension->toSchema(new Generic(Jr001UnknownModelDiagnosticTest_Resource::class, [new UnknownType]));

    $diagnostic = $context->diagnostics->all()->sole();

    expect($diagnostic)->toBeInstanceOf(Jr001UnknownModelDiagnostic::class)
        ->and($diagnostic->context())->toBeInstanceOf(ClassContext::class)
        ->and($diagnostic->context()->class)->toBe(Jr001UnknownModelDiagnosticTest_Resource::class);
});

it('does not report JR001 when the model type is known via mixin', function () {
    [$context, $extension] = jsonResourceDiagnosticFixture();

    $extension->toSchema(new Generic(Jr001UnknownModelDiagnosticTest_ResourceWithMixin::class, [new UnknownType]));

    expect($context->diagnostics->all())->toBeEmpty();
});

/**
 * @return array{0: OpenApiContext, 1: JsonResourceTypeToSchema}
 */
function jsonResourceDiagnosticFixture(): array
{
    $context = new OpenApiContext(new OpenApi('3.1.0'), new GeneratorConfig);
    $infer = app(Infer::class);
    $transformer = new TypeTransformer($infer, $context, [
        JsonResourceTypeToSchema::class,
    ]);

    return [
        $context,
        new JsonResourceTypeToSchema($infer, $transformer, $context->openApi->components, $context),
    ];
}

class Jr001UnknownModelDiagnosticTest_Resource extends JsonResource
{
    public function toArray(Request $request)
    {
        return [
            'name' => $this->name,
        ];
    }
}

/** @mixin Jr001UnknownModelDiagnosticTest_Model */
class Jr001UnknownModelDiagnosticTest_ResourceWithMixin extends JsonResource
{
    public function toArray(Request $request)
    {
        return [
            'name' => $this->name,
        ];
    }
}

class Jr001UnknownModelDiagnosticTest_Model extends \Illuminate\Database\Eloquent\Model
{
    protected $table = 'users';
}
