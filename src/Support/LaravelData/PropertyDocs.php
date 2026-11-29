<?php

namespace Fnematov\ScrambleLaravelData\Support\LaravelData;

use Fnematov\ScrambleLaravelData\Infer\Services\FileNameResolver;
use Fnematov\ScrambleLaravelData\Support\PhpDoc;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use ReflectionMethod;
use ReflectionProperty;
use Spatie\LaravelData\Support\Annotations\DataIterableAnnotationReader;
use Spatie\LaravelData\Support\DataProperty;

/**
 * What a Data property's docblock says that laravel-data's own type model does not keep: the key type
 * of a map annotated next to #[DataCollectionOf], and array shapes.
 */
class PropertyDocs
{
    /**
     * The property's `@var` type, or the constructor's `@param` for a promoted property, with class names resolved.
     */
    public static function type(ReflectionProperty $property): ?TypeNode
    {
        $declaringClass = $property->getDeclaringClass();
        $fileName = $declaringClass->getFileName();
        $nameResolver = $fileName ? FileNameResolver::createForFile($fileName) : null;

        $docComment = $property->getDocComment();
        $tag = $docComment === false ? null : (PhpDoc::parse($docComment, $nameResolver)->getVarTagValues()[0] ?? null);

        if ($tag) {
            return $tag->type;
        }

        $constructor = $declaringClass->getConstructor();

        if (! $property->isPromoted() || ! $constructor || ($constructorDoc = $constructor->getDocComment()) === false) {
            return null;
        }

        foreach (PhpDoc::parse($constructorDoc, $nameResolver)->getParamTagValues() as $param) {
            if ($param->parameterName === '$'.$property->getName()) {
                return $param->type;
            }
        }

        return null;
    }

    /**
     * laravel-data leaves iterableKeyType empty when #[DataCollectionOf] names the items, so the key is read from the docblock too.
     */
    public static function isTextKeyed(DataProperty $dataProperty, ReflectionProperty $property): bool
    {
        $keyType = $dataProperty->type->iterableKeyType;

        if ($keyType === null) {
            $annotations = app(DataIterableAnnotationReader::class);
            $keyType = $annotations->getForProperty($property)?->keyType;

            $constructor = $property->getDeclaringClass()->getConstructor();

            if ($keyType === null && $property->isPromoted() && $constructor instanceof ReflectionMethod) {
                $keyType = ($annotations->getForMethod($constructor)[$property->getName()] ?? null)?->keyType;
            }
        }

        return $keyType !== null && str_contains(strtolower($keyType), 'string');
    }

    /**
     * What the property's docblock says about it: its summary (else the `@var` or constructor `@param`
     * description), its `@example` values (JSON when they parse as JSON, text otherwise) and `@deprecated`.
     *
     * @return array{description: string, examples: list<array<mixed>|scalar|null>, deprecated: bool}
     */
    public static function meta(ReflectionProperty $property): array
    {
        $docComment = $property->getDocComment();
        $doc = $docComment === false ? null : PhpDoc::parse($docComment);

        $summary = $doc?->getAttribute('summary');
        $description = is_string($summary) ? $summary : '';
        $description = $description !== '' ? $description : trim($doc?->getVarTagValues()[0]->description ?? '');

        $constructor = $property->getDeclaringClass()->getConstructor();

        if ($description === '' && $property->isPromoted() && $constructor && ($constructorDoc = $constructor->getDocComment()) !== false) {
            foreach (PhpDoc::parse($constructorDoc)->getParamTagValues() as $param) {
                if ($param->parameterName === '$'.$property->getName()) {
                    $description = trim($param->description);
                }
            }
        }

        $examples = [];

        foreach ($doc?->getTagsByName('@example') ?? [] as $tag) {
            $value = trim((string) $tag->value);

            if ($value !== '') {
                $decoded = json_decode($value, true);
                $examples[] = json_last_error() === JSON_ERROR_NONE && (is_scalar($decoded) || is_array($decoded) || $decoded === null) ? $decoded : $value;
            }
        }

        return [
            'description' => $description,
            'examples' => $examples,
            'deprecated' => $doc !== null && $doc->getDeprecatedTagValues() !== [],
        ];
    }

    /**
     * The summary of the class docblock.
     */
    public static function classSummary(string $className): string
    {
        if (! class_exists($className) || ($docComment = (new \ReflectionClass($className))->getDocComment()) === false) {
            return '';
        }

        $summary = PhpDoc::parse($docComment)->getAttribute('summary');

        return is_string($summary) ? $summary : '';
    }

    public static function rebuildsInput(string $className): bool
    {
        return method_exists($className, 'prepareForPipeline')
            && ! str_starts_with((new ReflectionMethod($className, 'prepareForPipeline'))->getDeclaringClass()->getName(), 'Spatie\\LaravelData\\');
    }
}
