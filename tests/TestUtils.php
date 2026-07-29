<?php

namespace Fnematov\ScrambleLaravelData\Tests;

use Fnematov\ScrambleLaravelData\Infer\Definition\ClassDefinition;
use Fnematov\ScrambleLaravelData\Infer\Definition\FunctionLikeAstDefinition;
use Fnematov\ScrambleLaravelData\Infer\DefinitionBuilders\FunctionLikeAstDefinitionBuilder;
use Fnematov\ScrambleLaravelData\Infer\Reflector\MethodReflector;
use Fnematov\ScrambleLaravelData\Infer\Scope\Index;
use Fnematov\ScrambleLaravelData\Infer\Services\FileNameResolver;
use Fnematov\ScrambleLaravelData\PhpDoc\PhpDocTypeHelper;
use Fnematov\ScrambleLaravelData\Support\PhpDoc;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use PHPStan\PhpDocParser\Parser\TokenIterator;

class TestUtils
{
    public static function parseType(string $type): Type
    {
        [$lexer, $_, $typeParser] = PhpDoc::getTokenizerAndParser();

        $tokens = new TokenIterator($lexer->tokenize($type));

        $phpDocType = $typeParser->parse($tokens);

        return PhpDocTypeHelper::toType($phpDocType);
    }

    public static function buildAstFunctionDefinition(MethodReflector $reflector, ?ClassDefinition $classDefinition = null): FunctionLikeAstDefinition
    {
        $definition = (new FunctionLikeAstDefinitionBuilder(
            $reflector->name,
            $reflector->getAstNode(),
            app(Index::class),
            new FileNameResolver($reflector->getClassReflector()->getNameContext()),
            $classDefinition ?: new ClassDefinition($reflector->getClassReflector()->getReflection()->name)
        ))->build();

        $definition->definingClassName = $reflector->getClassReflector()->getReflection()->name;

        return $definition;
    }
}
