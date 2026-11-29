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
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\DeclaredRequestDataExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\ParameterExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RequestBodyExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesExtractor\ParametersExtractionResult;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use ReflectionNamedType;
use Spatie\LaravelData\Data;

class LaravelDataParameterExtractor implements ParameterExtractor
{
    public function __construct(
        private TypeTransformer $openApiTransformer,
    ) {}

    /**
     * @param  ParametersExtractionResult[]  $parameterExtractionResults
     * @return ParametersExtractionResult[]
     */
    public function handle(RouteInfo $routeInfo, array $parameterExtractionResults): array
    {
        $dataClassName = $this->getDataClassName($routeInfo);

        // A class declaring its input is documented by DeclaredRequestDataExtension instead.
        if (! $dataClassName || DeclaredRequestDataExtension::declaresInput($dataClassName)) {
            return $parameterExtractionResults;
        }

        $in = RequestBodyExtension::validatedInputLocation($routeInfo->method);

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
            if (! $property instanceof Type) {
                continue;
            }

            $parameter = Parameter::make($name, $in)
                ->setSchema(Schema::fromType($property));

            if (in_array($name, $schema->required)) {
                $parameter->required(true);
            }

            $parameters[] = $parameter;
        }

        // sourceClass tells the FormRequest extractor, which also sees a Data class with rules(), to stand down.
        $parameterExtractionResults[] = new ParametersExtractionResult(
            parameters: $parameters,
            schemaName: $schemaName,
            sourceClass: $dataClassName,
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

        foreach ($reflectionAction->getParameters() as $param) {
            $type = $param->getType();

            if ($type instanceof ReflectionNamedType && class_exists($type->getName()) && is_subclass_of($type->getName(), Data::class)) {
                return $type->getName();
            }
        }

        return null;
    }
}
