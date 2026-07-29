<?php

namespace Fnematov\ScrambleLaravelData\Tests\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralIntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\BinaryFileResponseToSchema;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

beforeEach(function () {
    $this->components = new Components;
    $this->context = new OpenApiContext((new OpenApi('3.1.0'))->setComponents($this->components), new GeneratorConfig);
    $this->transformer = new TypeTransformer(app(Infer::class), $this->context, [
        BinaryFileResponseToSchema::class,
    ]);
});

it('transforms basic inferred type to response', function () {
    // $type = getStatementType("response()->download(base_path('/tmp/wow.txt'))");
    $type = (new Generic(BinaryFileResponse::class, [
        new UnknownType,
        new LiteralIntegerType(200),
        new ArrayType,
        new LiteralStringType('attachment'),
    ]))->mergeAttributes([
        'mimeType' => 'text/plain',
        'contentDisposition' => 'attachment; filename=wow.txt',
    ]);

    $response = $this->transformer->toResponse($type);

    expect($response->headers)->toHaveKey('Content-Disposition')
        ->and($response->headers['Content-Disposition']->example)->toBe('attachment; filename=wow.txt')
        ->and($response->content)->toHaveKey('text/plain')
        ->and($response->getContent('text/plain')->toArray())->toBe(['type' => 'string']);
});
