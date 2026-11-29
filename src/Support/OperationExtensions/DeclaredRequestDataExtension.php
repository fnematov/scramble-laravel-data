<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions;

use Fnematov\ScrambleLaravelData\Attributes\QueryParametersFrom;
use Fnematov\ScrambleLaravelData\Attributes\RequestBody;
use Fnematov\ScrambleLaravelData\Extensions\OperationExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\RequestBodyObject;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\LaravelDataTypeToSchema;
use ReflectionClass;
use ReflectionFunctionAbstract;
use ReflectionNamedType;
use Spatie\LaravelData\Data;

/**
 * The request body and query parameters declared with #[RequestBody] and #[QueryParametersFrom]: on the action, for
 * input it reads from the request instead of taking as an argument, or on the class of the Data argument it takes,
 * whose declared input then replaces its own schema. The action's declaration of a kind wins over its argument's.
 */
class DeclaredRequestDataExtension extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $action = $routeInfo->reflectionAction();

        if (! $action) {
            return;
        }

        $argument = self::dataArgument($action);
        $bodies = self::bodies($action) ?: ($argument ? self::bodies(new ReflectionClass($argument)) : []);
        $queries = self::queries($action) ?: ($argument ? self::queries(new ReflectionClass($argument)) : []);

        self::document($operation, $bodies, $queries, $this->openApiTransformer);
    }

    /**
     * Documents what a class declares on an operation an extension builds itself (several routes sharing one action,
     * say); false when the class declares nothing.
     *
     * @param  class-string  $class
     */
    public static function documentDeclaredOn(Operation $operation, string $class, TypeTransformer $transformer): bool
    {
        $reflection = new ReflectionClass($class);
        $bodies = self::bodies($reflection);
        $queries = self::queries($reflection);

        self::document($operation, $bodies, $queries, $transformer);

        return $bodies !== [] || $queries !== [];
    }

    /**
     * Whether a class declares the input documented for it, so its own schema is not.
     */
    public static function declaresInput(string $class): bool
    {
        if (! class_exists($class)) {
            return false;
        }

        $reflection = new ReflectionClass($class);

        return $reflection->getAttributes(RequestBody::class) !== [] || $reflection->getAttributes(QueryParametersFrom::class) !== [];
    }

    /**
     * @return class-string<Data>|null
     */
    public static function dataArgument(ReflectionFunctionAbstract $action): ?string
    {
        foreach ($action->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && class_exists($type->getName()) && is_subclass_of($type->getName(), Data::class)) {
                return $type->getName();
            }
        }

        return null;
    }

    /**
     * @param  ReflectionFunctionAbstract|ReflectionClass<*>  $target
     * @return list<RequestBody>
     */
    private static function bodies(ReflectionFunctionAbstract|ReflectionClass $target): array
    {
        return array_map(fn ($attribute) => $attribute->newInstance(), $target->getAttributes(RequestBody::class));
    }

    /**
     * @param  ReflectionFunctionAbstract|ReflectionClass<*>  $target
     * @return list<string>
     */
    private static function queries(ReflectionFunctionAbstract|ReflectionClass $target): array
    {
        return array_map(fn ($attribute) => $attribute->newInstance()->class, $target->getAttributes(QueryParametersFrom::class));
    }

    /**
     * @param  list<RequestBody>  $bodies
     * @param  list<string>  $queries
     */
    private static function document(Operation $operation, array $bodies, array $queries, TypeTransformer $transformer): void
    {
        if ($bodies !== []) {
            $operation->addRequestBodyObject(self::requestBody($bodies, $transformer));
        }

        foreach ($queries as $class) {
            self::addQueryParameters($operation, $class, $transformer);
        }
    }

    /**
     * @param  list<RequestBody>  $bodies
     */
    private static function requestBody(array $bodies, TypeTransformer $transformer): RequestBodyObject
    {
        $body = RequestBodyObject::make()->required(array_reduce($bodies, fn (bool $carry, RequestBody $b) => $carry || $b->required, false));

        foreach ($bodies as $declared) {
            $schema = self::schema($declared->class, $transformer);
            $body->setContent($declared->contentType, $schema instanceof Reference ? $schema : Schema::fromType($schema));

            if ($declared->description !== null) {
                $body->description($declared->description);
            }
        }

        return $body;
    }

    private static function schema(string $class, TypeTransformer $transformer): Type
    {
        if (is_subclass_of($class, Data::class)) {
            return LaravelDataTypeToSchema::dataReference($class, $transformer, $transformer->getComponents(), input: true);
        }

        return $transformer->transform(new ObjectType($class));
    }

    private static function addQueryParameters(Operation $operation, string $class, TypeTransformer $transformer): void
    {
        if (! is_subclass_of($class, Data::class)) {
            return;
        }

        $schema = LaravelDataTypeToSchema::buildSchemaFromDataClass($class, $transformer, $transformer->getComponents(), input: true);
        $documented = collect($operation->parameters)->map(fn ($p) => $p instanceof Parameter ? $p->in.'.'.$p->name : null)->filter()->all();
        $parameters = [];

        foreach ($schema->properties as $name => $property) {
            if ($property === null || in_array('query.'.$name, $documented, true)) {
                continue;
            }

            $parameter = Parameter::make($name, 'query')->setSchema(Schema::fromType($property));

            if (in_array($name, $schema->required, true)) {
                $parameter->required(true);
            }

            $parameters[] = $parameter;
        }

        $operation->addParameters($parameters);
    }
}
