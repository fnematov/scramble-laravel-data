<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\FormRequestParametersExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\ParameterExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RequestBodyExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesExtractor\ParametersExtractionResult;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use ReflectionNamedType;
use ReflectionParameter;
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
        if (! $dataClassName = $this->getDataClassName($routeInfo)) {
            return $parameterExtractionResults;
        }

        // Data classes with rules() are also detected by FormRequestParametersExtractor.
        // Tell it to skip this class since we handle it here with better type resolution.
        FormRequestParametersExtractor::ignoreInstanceOf($dataClassName);

        $in = in_array(mb_strtolower($routeInfo->method), RequestBodyExtension::HTTP_METHODS_WITHOUT_REQUEST_BODY)
            ? 'query'
            : 'body';

        $components = $this->openApiTransformer->getComponents();

        $schema = LaravelDataTypeToSchema::buildSchemaFromDataClass($dataClassName, $this->openApiTransformer, $components, input: true);

        $parameters = [];

        foreach ($schema->properties as $name => $property) {
            $parameter = Parameter::make($name, $in)
                ->setSchema(Schema::fromType($property));

            if (in_array($name, $schema->required)) {
                $parameter->required(true);
            }

            $parameters[] = $parameter;
        }

        $schemaName = LaravelDataTypeToSchema::inputSchemaKey($dataClassName);

        if ($in === 'body' && ! $components->hasSchema($schemaName)) {
            $components->addSchema($schemaName, Schema::fromType($schema));
        }

        $parameterExtractionResults[] = new ParametersExtractionResult(
            parameters: $parameters,
            schemaName: $schemaName,
        );

        return $parameterExtractionResults;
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
