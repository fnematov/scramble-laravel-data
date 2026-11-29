<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor;

use Fnematov\ScrambleLaravelData\Attributes\SchemaName;
use Fnematov\ScrambleLaravelData\Diagnostics\DiagnosticsCollector;
use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RequestBodyExtension;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesEvaluator\ComposedFormRequestRulesEvaluator;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesExtractor\GeneratesParametersFromRules;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesExtractor\ParametersExtractionResult;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Fnematov\ScrambleLaravelData\Support\SchemaClassDocReflector;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use Illuminate\Support\Arr;
use PhpParser\PrettyPrinter;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

class FormRequestParametersExtractor implements ParameterExtractor
{
    use GeneratesParametersFromRules;

    /**
     * @var class-string<mixed>[]
     */
    private static array $ignoredInstancesOf = [];

    public function __construct(
        private PrettyPrinter $printer,
        private TypeTransformer $openApiTransformer,
        private DiagnosticsCollector $diagnostics,
    ) {}

    public function handle(RouteInfo $routeInfo, array $parameterExtractionResults): array
    {
        if (! $requestClassName = $this->getFormRequestClassName($routeInfo)) {
            return $parameterExtractionResults;
        }

        if ($this->isIgnored($requestClassName) || $this->isExtracted($requestClassName, $parameterExtractionResults)) {
            return $parameterExtractionResults;
        }

        $parameterExtractionResults[] = $this->extractFormRequestParameters($requestClassName, $routeInfo);

        return $parameterExtractionResults;
    }

    /**
     * @param  class-string<mixed>|class-string<mixed>[]  $ignoredClasses
     */
    public static function ignoreInstanceOf(string|array $ignoredClasses): void
    {
        $ignoredClasses = Arr::wrap($ignoredClasses);

        foreach ($ignoredClasses as $ignoredClass) {
            if (! in_array($ignoredClass, self::$ignoredInstancesOf, true)) {
                self::$ignoredInstancesOf[] = $ignoredClass;
            }
        }
    }

    private function getFormRequestClassName(RouteInfo $routeInfo): ?string
    {
        if (! $reflectionAction = $routeInfo->reflectionAction()) {
            return null;
        }

        /** @var ReflectionParameter $requestParam */
        if (! $requestParam = collect($reflectionAction->getParameters())->first($this->isCustomRequestParam(...))) {
            return null;
        }

        $requestClassName = $requestParam->getType()->getName();

        $reflectionClass = new ReflectionClass($requestClassName);

        // If the classname is actually an interface, it may be bound to the container.
        if (! $reflectionClass->isInstantiable() && app()->bound($requestClassName)) {
            $classInstance = app()->getBindings()[$requestClassName]['concrete'](app());
            $requestClassName = $classInstance::class;
        }

        return $requestClassName;
    }

    private function isCustomRequestParam(ReflectionParameter $reflectionParameter): bool
    {
        if (! $reflectionParameter->getType() instanceof ReflectionNamedType) {
            return false;
        }

        $className = $reflectionParameter->getType()->getName();

        return method_exists($className, 'rules');
    }

    private function isIgnored(string $className): bool
    {
        foreach (self::$ignoredInstancesOf as $ignoredClass) {
            if (is_a($className, $ignoredClass, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * An earlier extractor of this route (the Data one, say) already documented the class.
     *
     * @param  ParametersExtractionResult[]  $parameterExtractionResults
     */
    private function isExtracted(string $className, array $parameterExtractionResults): bool
    {
        foreach ($parameterExtractionResults as $result) {
            if ($result->sourceClass === $className) {
                return true;
            }
        }

        return false;
    }

    public function extractFormRequestParameters(string $requestClassName, RouteInfo $routeInfo): ParametersExtractionResult
    {
        $classReflector = Infer\Reflector\ClassReflector::make($requestClassName);

        $reflection = $classReflector->getReflection();

        $phpDocReflector = SchemaClassDocReflector::createFromDocString($reflection->getDocComment() ?: '');

        $schemaNameAttr = ($reflection->getAttributes(SchemaName::class)[0] ?? null)?->newInstance();
        $schemaName = ($phpDocReflector->getTagValue('@ignoreSchema')->value ?? null) !== null
            ? null
            : ($schemaNameAttr ? ($schemaNameAttr->input ?? $schemaNameAttr->name) : $phpDocReflector->getSchemaName($requestClassName));

        return new ParametersExtractionResult(
            parameters: $this->makeParameters(
                rules: (new ComposedFormRequestRulesEvaluator($this->printer, $classReflector, $routeInfo->method, $this->diagnostics->forClass($requestClassName), $routeInfo))->handle(),
                typeTransformer: $this->openApiTransformer,
                rulesDocsRetriever: new TypeBasedRulesDocumentationRetriever(
                    $routeInfo->getScope(),
                    new MethodCallReferenceType(new ObjectType($requestClassName), 'rules', []),
                ),
                in: RequestBodyExtension::validatedInputLocation($routeInfo->method),
            ),
            schemaName: $schemaName,
            description: $phpDocReflector->getDescription(),
            sourceClass: $requestClassName,
        );
    }
}
