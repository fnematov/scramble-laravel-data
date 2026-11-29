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
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\LaravelDataTypeToSchema;
use Spatie\LaravelData\Data;

/**
 * The request body and query parameters an action declares with #[RequestBody] and #[QueryParametersFrom],
 * for input it reads from the request instead of taking as an argument.
 */
class DeclaredRequestDataExtension extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $action = $routeInfo->reflectionAction();

        if (! $action) {
            return;
        }

        $bodies = array_map(fn ($attribute) => $attribute->newInstance(), $action->getAttributes(RequestBody::class));

        if ($bodies !== []) {
            $operation->addRequestBodyObject($this->requestBody($bodies));
        }

        foreach ($action->getAttributes(QueryParametersFrom::class) as $attribute) {
            $this->addQueryParameters($operation, $attribute->newInstance()->class);
        }
    }

    /**
     * @param  list<RequestBody>  $bodies
     */
    private function requestBody(array $bodies): RequestBodyObject
    {
        $body = RequestBodyObject::make()->required(array_reduce($bodies, fn (bool $carry, RequestBody $b) => $carry || $b->required, false));

        foreach ($bodies as $declared) {
            $schema = $this->schema($declared->class);
            $body->setContent($declared->contentType, $schema instanceof Reference ? $schema : Schema::fromType($schema));

            if ($declared->description !== null) {
                $body->description($declared->description);
            }
        }

        return $body;
    }

    private function schema(string $class): \Fnematov\ScrambleLaravelData\Support\Generator\Types\Type
    {
        if (is_subclass_of($class, Data::class)) {
            return LaravelDataTypeToSchema::dataReference($class, $this->openApiTransformer, $this->openApiTransformer->getComponents(), input: true);
        }

        return $this->openApiTransformer->transform(new ObjectType($class));
    }

    private function addQueryParameters(Operation $operation, string $class): void
    {
        if (! is_subclass_of($class, Data::class)) {
            return;
        }

        $schema = LaravelDataTypeToSchema::buildSchemaFromDataClass($class, $this->openApiTransformer, $this->openApiTransformer->getComponents(), input: true);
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
