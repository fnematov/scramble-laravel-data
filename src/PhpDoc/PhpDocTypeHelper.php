<?php

namespace Fnematov\ScrambleLaravelData\PhpDoc;

use Fnematov\ScrambleLaravelData\Support\Type\ArrayItemType_;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\BooleanType;
use Fnematov\ScrambleLaravelData\Support\Type\FloatType;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\GenericClassStringType;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerRangeType;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\IntersectionType;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralBooleanType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralIntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\MixedType;
use Fnematov\ScrambleLaravelData\Support\Type\NullType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\SelfType;
use Fnematov\ScrambleLaravelData\Support\Type\StringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\Union;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;
use Illuminate\Support\Collection;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprFloatNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprIntegerNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeItemNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayTypeNode;
use PHPStan\PhpDocParser\Ast\Type\CallableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\CallableTypeParameterNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IntersectionTypeNode;
use PHPStan\PhpDocParser\Ast\Type\NullableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\ThisTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;

class PhpDocTypeHelper
{
    public static function toType(TypeNode $type): Type
    {
        $result = self::toTypeWithoutAttributes($type);
        $result->setAttribute('source', 'phpDoc');

        return $result;
    }

    private static function toTypeWithoutAttributes(TypeNode $type): Type
    {
        if ($type instanceof NullableTypeNode) {
            return new Union([
                self::toType($type->type),
                new NullType,
            ]);
        }

        if ($type instanceof GenericTypeNode && $type->type->name === 'int') {
            return self::handleGenericInteger($type->genericTypes);
        }

        if ($type instanceof IdentifierTypeNode) {
            return self::handleIdentifierNode($type);
        }

        if ($type instanceof ArrayShapeNode) {
            return new KeyedArrayType(array_map(
                function (ArrayShapeItemNode $t) {
                    $keyName = $t->keyName instanceof IdentifierTypeNode
                        ? $t->keyName->name
                        : $t->keyName->value ?? null;

                    return new ArrayItemType_(
                        $keyName,
                        static::toType($t->valueType),
                        $t->optional,
                    );
                },
                $type->items,
            ));
        }

        if ($type instanceof ArrayTypeNode) {
            return new ArrayType(
                value: static::toType($type->type),
            );
        }

        if ($type instanceof GenericTypeNode) {
            if ($type->type->name === 'array') {
                if (count($type->genericTypes) === 1) {
                    return new ArrayType(
                        value: static::toType($type->genericTypes[0]),
                    );
                }

                return new ArrayType(
                    value: static::toType($type->genericTypes[1]),
                    key: static::toType($type->genericTypes[0]),
                );
            }

            if ($type->type->name === 'class-string') {
                return new GenericClassStringType(static::toType($type->genericTypes[0]));
            }

            if ($type->type->name === 'list') {
                $valueType = isset($type->genericTypes[0]) ? static::toType($type->genericTypes[0]) : new MixedType;

                return new ArrayType(value: $valueType);
            }

            if (! ($typeObject = static::toType($type->type)) instanceof ObjectType) {
                return $typeObject;
            }

            return new Generic(
                $typeObject->name,
                array_map(
                    fn ($type) => static::toType($type),
                    $type->genericTypes,
                )
            );
        }

        if ($type instanceof IntersectionTypeNode) {
            return new IntersectionType(array_map(
                fn ($t) => static::toType($t),
                $type->types,
            ));
        }

        if ($type instanceof ThisTypeNode) {
            return new SelfType(''/** ??? */);
        }

        if ($type instanceof UnionTypeNode) {
            return self::normalizeLaravelCollectionArrayUnion(new Union(array_map(
                fn ($t) => static::toType($t),
                $type->types,
            )));
        }

        if ($type instanceof ConstTypeNode) {
            if ($type->constExpr instanceof ConstExprStringNode) {
                return new LiteralStringType($type->constExpr->value);
            }

            if ($type->constExpr instanceof ConstExprIntegerNode) {
                $literal = $type->constExpr->value;

                return self::parseHexLiteralType($literal)
                    ?? self::parseDecimalLiteralType($literal)
                    ?? new LiteralIntegerType(self::parseIntegerLiteral($literal));
            }

            if ($type->constExpr instanceof ConstExprFloatNode) {
                return new FloatType; // todo: float literal?
            }
        }

        if ($type instanceof CallableTypeNode) {
            return new FunctionType(
                name: '{closure}',
                arguments: array_map(
                    fn (CallableTypeParameterNode $n) => self::toType($n->type),
                    $type->parameters,
                ),
                returnType: self::toType($type->returnType),
            );
        }

        return new UnknownType('Unknown phpDoc type ['.$type.']');
    }

    /**
     * Rewrites the legacy Laravel/PhpStorm idiom `Collection|T[]` (and Eloquent
     * Collection equivalents) into `Collection<int, T>`. Optionally keeps other
     * union members such as `null`.
     */
    private static function normalizeLaravelCollectionArrayUnion(Union $union): Type
    {
        $collectionTypes = [];
        $arrayTypes = [];
        $otherTypes = [];

        foreach ($union->types as $type) {
            if (
                $type instanceof ObjectType
                && ! $type instanceof Generic
                && $type->isInstanceOf(Collection::class)
            ) {
                $collectionTypes[] = $type;

                continue;
            }

            if (
                $type instanceof ArrayType
                && $type->key instanceof IntegerType
                && ! $type->value instanceof MixedType
            ) {
                $arrayTypes[] = $type;

                continue;
            }

            $otherTypes[] = $type;
        }

        if (count($collectionTypes) !== 1 || count($arrayTypes) !== 1) {
            return $union;
        }

        return Union::wrap([
            new Generic($collectionTypes[0]->name, [
                new IntegerType,
                $arrayTypes[0]->value,
            ]),
            ...$otherTypes,
        ]);
    }

    private static function handleIdentifierNode(IdentifierTypeNode $type)
    {
        if (in_array($type->name, [
            'string',
            'non-empty-string',
            'callable-string',
            'numeric-string',
            'non-falsy-string',
            'truthy-string',
            'literal-string',
            'lowercase-string',
            'uppercase-string',
            'non-empty-lowercase-string',
            'non-empty-uppercase-string',
            'non-empty-literal-string',
        ])) {
            return new StringType;
        }
        if (in_array($type->name, ['float', 'double'])) {
            return new FloatType;
        }
        if (in_array($type->name, [
            'int',
            'integer',
            'positive-int',
            'negative-int',
            'non-positive-int',
            'non-negative-int',
            'non-zero-int',
        ])) {
            return match ($type->name) {
                'int', 'integer', 'non-zero-int' => new IntegerType,
                'positive-int' => new IntegerRangeType(min: 1),
                'negative-int' => new IntegerRangeType(max: -1),
                'non-positive-int' => new IntegerRangeType(max: 0),
                'non-negative-int' => new IntegerRangeType(min: 0),
            };
        }
        if (in_array($type->name, ['bool', 'boolean'])) {
            return new BooleanType;
        }
        if ($type->name === 'true') {
            return new LiteralBooleanType(true);
        }
        if ($type->name === 'false') {
            return new LiteralBooleanType(false);
        }
        if ($type->name === 'scalar') {
            // @todo: Scalar variables are those containing an int, float, string or bool.
            return new StringType;
        }
        if ($type->name === 'array') {
            return new ArrayType;
        }
        if ($type->name === 'array-key') {
            return new Union([
                new IntegerType,
                new StringType,
            ]);
        }
        if ($type->name === 'list') {
            return new ArrayType;
        }
        if ($type->name === 'object') {
            return new ObjectType('\stdClass');
        }
        if ($type->name === 'null') {
            return new NullType;
        }
        if ($type->name === 'mixed') {
            return new MixedType;
        }

        return new ObjectType($type->name);
    }

    /**
     * The PHPDoc parser keeps an integer literal as written, so `0x1F`, `0b101`, `0o17` and `017` arrive as strings
     * that PHP does not convert to the integer they denote.
     */
    private static function parseIntegerLiteral(string $literal): int
    {
        $isNegative = str_starts_with($literal, '-');
        $digits = ltrim($literal, '+-');

        $value = match (true) {
            str_starts_with(strtolower($digits), '0x') => hexdec(substr($digits, 2)),
            str_starts_with(strtolower($digits), '0b') => bindec(substr($digits, 2)),
            str_starts_with(strtolower($digits), '0o') => octdec(substr($digits, 2)),
            strlen($digits) > 1 && $digits[0] === '0' => octdec(substr($digits, 1)),
            default => (int) $digits,
        };

        return $isNegative ? -(int) $value : (int) $value;
    }

    /**
     * phpdoc-parser 2.4+ hands every integer literal over in decimal, and `(int)` saturates one beyond the int range
     * to PHP_INT_MAX instead of rejecting it.
     */
    private static function parseDecimalLiteralType(string $literal): ?IntegerType
    {
        if (! preg_match('/^[+-]?(0|[1-9][0-9]*)$/', $literal)) {
            return null;
        }

        $value = filter_var(ltrim($literal, '+'), FILTER_VALIDATE_INT);

        return $value === false ? new IntegerType : new LiteralIntegerType($value);
    }

    private static function parseHexLiteralType(string $literal): ?IntegerType
    {
        $isNegative = str_starts_with($literal, '-');
        $digits = ltrim($literal, '+-');

        if (! str_starts_with(strtolower($digits), '0x')) {
            return null;
        }

        $hexDigits = ltrim(strtolower(substr($digits, 2)), '0');
        $limit = $isNegative ? dechex(PHP_INT_MIN) : dechex(PHP_INT_MAX);

        if (strlen($hexDigits) > strlen($limit)
            || (strlen($hexDigits) === strlen($limit) && strcmp($hexDigits, $limit) > 0)) {
            return new IntegerType;
        }

        if ($isNegative && $hexDigits === $limit) {
            return new LiteralIntegerType(PHP_INT_MIN);
        }

        return new LiteralIntegerType(self::parseIntegerLiteral($literal));
    }

    /**
     * @param  TypeNode[]  $genericTypes
     */
    private static function handleGenericInteger(array $genericTypes): IntegerType
    {
        if (count($genericTypes) !== 2) {
            return new IntegerType;
        }

        if (! ($genericTypes[0] instanceof ConstTypeNode || $genericTypes[0] instanceof IdentifierTypeNode)) {
            return new IntegerType;
        }

        if ($genericTypes[0] instanceof ConstTypeNode && ! $genericTypes[0]->constExpr instanceof ConstExprIntegerNode) {
            return new IntegerType;
        }

        if ($genericTypes[0] instanceof IdentifierTypeNode && $genericTypes[0]->name !== 'min') {
            return new IntegerType;
        }

        if (! ($genericTypes[1] instanceof ConstTypeNode || $genericTypes[1] instanceof IdentifierTypeNode)) {
            return new IntegerType;
        }

        if ($genericTypes[1] instanceof ConstTypeNode && ! $genericTypes[1]->constExpr instanceof ConstExprIntegerNode) {
            return new IntegerType;
        }

        if ($genericTypes[1] instanceof IdentifierTypeNode && $genericTypes[1]->name !== 'max') {
            return new IntegerType;
        }

        $min = $genericTypes[0] instanceof ConstTypeNode
            ? self::parseIntegerLiteral($genericTypes[0]->constExpr->value)
            : null;

        $max = $genericTypes[1] instanceof ConstTypeNode
            ? self::parseIntegerLiteral($genericTypes[1]->constExpr->value)
            : null;

        return new IntegerRangeType(
            min: $min,
            max: $max,
        );
    }
}
