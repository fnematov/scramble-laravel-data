<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions;

use Fnematov\ScrambleLaravelData\Attributes\Before;
use Fnematov\ScrambleLaravelData\Attributes\InputFrom;
use Fnematov\ScrambleLaravelData\Attributes\Next;
use Fnematov\ScrambleLaravelData\Attributes\Source;
use Fnematov\ScrambleLaravelData\Attributes\UserInput;
use Fnematov\ScrambleLaravelData\Contracts\RelationProvider;
use Fnematov\ScrambleLaravelData\Extensions\OperationExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\LaravelDataTypeToSchema;
use ReflectionNamedType;
use ReflectionProperty;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Support\DataConfig;

/**
 * Collects an operation's relations — declared on the action, on its request Data's properties and by the
 * configured providers — for {@see \Fnematov\ScrambleLaravelData\Support\Relations\RelationsDocumentTransformer},
 * which resolves them once every operation is known.
 */
class RelationsExtension extends OperationExtension
{
    public const ATTRIBUTE = 'relations';

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $relations = [
            ...$this->declared($routeInfo),
            ...$this->fromRequestData($routeInfo),
            ...$this->fromProviders($routeInfo),
        ];

        $operation->setAttribute('routeName', $routeInfo->route->getName());
        $operation->setAttribute('routeUri', strtoupper($routeInfo->method).' /'.ltrim($routeInfo->route->uri(), '/'));
        $operation->setAttribute(self::ATTRIBUTE, $relations);
    }

    /**
     * @return list<InputFrom|UserInput|Next|Before>
     */
    private function declared(RouteInfo $routeInfo): array
    {
        $reflection = $routeInfo->reflectionAction();

        if (! $reflection) {
            return [];
        }

        $relations = [];

        foreach ($reflection->getAttributes() as $attribute) {
            if (in_array($attribute->getName(), [InputFrom::class, UserInput::class, Next::class, Before::class], true)) {
                /** @var InputFrom|UserInput|Next|Before $relation */
                $relation = $attribute->newInstance();
                $relations[] = $relation;
            }
        }

        return $relations;
    }

    /**
     * @return list<InputFrom>
     */
    private function fromRequestData(RouteInfo $routeInfo): array
    {
        $relations = [];

        foreach ($routeInfo->reflectionAction()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && is_a($type->getName(), Data::class, true)) {
                array_push($relations, ...$this->dataSources($type->getName(), ''));
            }
        }

        return $relations;
    }

    /**
     * @param  class-string<Data>  $className
     * @param  array<class-string, true>  $visiting
     * @return list<InputFrom>
     */
    private function dataSources(string $className, string $prefix, array $visiting = []): array
    {
        if (isset($visiting[$className])) {
            return [];
        }

        $visiting[$className] = true;
        $relations = [];

        foreach (app(DataConfig::class)->getDataClass($className)->properties as $property) {
            if ($property->computed) {
                continue;
            }

            $field = $prefix.LaravelDataTypeToSchema::mappedName($property, true);
            $reflection = new ReflectionProperty($className, $property->name);

            foreach ($reflection->getAttributes(Source::class) as $attribute) {
                $source = $attribute->newInstance();
                $relations[] = new InputFrom($field, $source->route, $source->path, $source->note);
            }

            $nested = $property->type->dataClass;

            if (is_string($nested) && is_a($nested, Data::class, true)) {
                $suffix = $property->type->kind->isDataObject() ? '.' : '[].';
                array_push($relations, ...$this->dataSources($nested, $field.$suffix, $visiting));
            }
        }

        return $relations;
    }

    /**
     * @return list<InputFrom|UserInput|Next|Before>
     */
    private function fromProviders(RouteInfo $routeInfo): array
    {
        $relations = [];

        foreach ((array) config('scramble.relations.providers', []) as $providerClass) {
            $provider = is_string($providerClass) ? app($providerClass) : $providerClass;

            if (! $provider instanceof RelationProvider) {
                continue;
            }

            foreach ($provider->relations($routeInfo->route) as $relation) {
                $relations[] = $relation;
            }
        }

        return $relations;
    }
}
