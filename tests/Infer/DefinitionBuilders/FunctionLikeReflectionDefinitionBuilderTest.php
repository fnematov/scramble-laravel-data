<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer\DefinitionBuilders;

use Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders\FunctionLikeReflectionDefinitionBuilder;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use ReflectionMethod;

test('builds the definition for is_null', function () {
    $def = (new FunctionLikeReflectionDefinitionBuilder('is_null'))->build();

    expect($def->type->toString())->toBe('(mixed): boolean');
});

test('builds the definition for phpstan-this-out', function () {
    $def = (new FunctionLikeReflectionDefinitionBuilder(
        'updateSelfOut',
        new ReflectionMethod(PhpstanThisOut_FunctionLikeReflectionDefinitionBuilderTest::class, 'updateSelfOut'),
        collect(['T' => new TemplateType('T')]),
    ))->build();

    expect($def->getSelfOutType()?->toString())->toBe('self<int>');
})->skip(fn () => ! method_exists(\PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode::class, 'getSelfOutTypeTagValues'));

/**
 * @template T
 */
class PhpstanThisOut_FunctionLikeReflectionDefinitionBuilderTest
{
    /**
     * @return $this
     *
     * @phpstan-this-out static<int>
     */
    public function updateSelfOut(): self
    {
        return $this;
    }
}
