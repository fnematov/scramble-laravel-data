<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\UnknownType;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\FormRequestParametersExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\ParameterExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesExtractor\ParametersExtractionResult;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use ReflectionNamedType;
use ReflectionParameter;
use Spatie\LaravelData\Data;

class LaravelDataParameterExtractor implements ParameterExtractor
{
    private const QUERY_METHODS = ['get', 'head'];

    public function __construct(
        private TypeTransformer $openApiTransformer,
    ) {}

    /**
     * @param  ParametersExtractionResult[]  $parameterExtractionResults
     * @return ParametersExtractionResult[]
     */
    public function handle(RouteInfo $routeInfo, array $parameterExtractionResults): array
    {
        if (! $dataClassName = $this->getDataClassName($routeInfo)) {
            return $parameterExtractionResults;
        }

        // Data classes with rules() are also detected by FormRequestParametersExtractor.
        // Tell it to skip this class since we handle it here with better type resolution.
        FormRequestParametersExtractor::ignoreInstanceOf($dataClassName);

        // Laravel reads a DELETE body, and a field like a password must not end up in the URL.
        $in = in_array(mb_strtolower($routeInfo->method), self::QUERY_METHODS, true)
            ? 'query'
            : 'body';

        $components = $this->openApiTransformer->getComponents();
        $schemaName = LaravelDataTypeToSchema::inputSchemaKey($dataClassName);
        $registered = $components->hasSchema($schemaName);

        if (! $registered) {
            // Placeholder first, so a self-referencing class resolves to its own reference.
            $components->addSchema($schemaName, Schema::fromType(new UnknownType));
        }

        $schema = LaravelDataTypeToSchema::buildSchemaFromDataClass($dataClassName, $this->openApiTransformer, $components, input: true);

        if (! $registered) {
            $in === 'body' || $this->references($schema, $schemaName)
                ? $components->addSchema($schemaName, Schema::fromType($schema))
                : $components->removeSchema($schemaName);
        }

        $parameters = [];

        foreach ($schema->properties as $name => $property) {
            $parameter = Parameter::make($name, $in)
                ->setSchema(Schema::fromType($property));

            if (in_array($name, $schema->required)) {
                $parameter->required(true);
            }

            $parameters[] = $parameter;
        }

        $parameterExtractionResults[] = new ParametersExtractionResult(
            parameters: $parameters,
            schemaName: $schemaName,
        );

        return $parameterExtractionResults;
    }

    private function references(Type $type, string $schemaName): bool
    {
        if ($type instanceof Reference) {
            return $type->fullName === $schemaName;
        }

        if ($type instanceof ArrayType) {
            return $this->references($type->items, $schemaName);
        }

        if ($type instanceof ObjectType) {
            foreach ($type->properties as $property) {
                if ($property && $this->references($property, $schemaName)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function getDataClassName(RouteInfo $routeInfo): ?string
    {
        if (! $reflectionAction = $routeInfo->reflectionAction()) {
            return null;
        }

        /** @var ReflectionParameter|null $dataParam */
        $dataParam = collect($reflectionAction->getParameters())->first(function (ReflectionParameter $param) {
            $type = $param->getType();

            if (! $type instanceof ReflectionNamedType) {
                return false;
            }

            $className = $type->getName();

            return class_exists($className) && is_subclass_of($className, Data::class);
        });

        if (! $dataParam) {
            return null;
        }

        return $dataParam->getType()->getName();
    }
}
