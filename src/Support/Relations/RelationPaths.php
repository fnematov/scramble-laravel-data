<?php

namespace Fnematov\ScrambleLaravelData\Support\Relations;

use Fnematov\ScrambleLaravelData\Support\Generator\Combined\AllOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\AnyOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\OneOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\MediaType;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\RequestBodyObject;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;

/**
 * Whether a relation's field is in an operation's request and its source path in an operation's response. A
 * path is dotted, `[]` stepping into array items (`lines[].product_id`, `data[].id`). A schema the document
 * cannot see into (untyped, an external reference) is given the benefit of the doubt.
 */
class RelationPaths
{
    private const UNKNOWN = null;

    public function __construct(
        private Components $components,
    ) {}

    public function requestHas(Operation $operation, string $field): bool
    {
        foreach ($operation->parameters as $parameter) {
            $parameter = $this->resolve($parameter);

            if ($parameter instanceof Parameter && $parameter->name === $field) {
                return true;
            }
        }

        $body = $this->resolve($operation->requestBodyObject);

        if (! $body instanceof RequestBodyObject) {
            return false;
        }

        foreach (array_keys($body->content) as $mediaType) {
            if ($this->has($this->mediaSchema($body->getContent($mediaType)), $field) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Null when the operation has no 2xx response the document can see into.
     */
    public function responseHas(Operation $operation, string $path): ?bool
    {
        $verdict = self::UNKNOWN;

        foreach ($operation->responses ?? [] as $response) {
            $response = $this->resolve($response);

            if (! $response instanceof Response || (int) $response->code < 200 || (int) $response->code >= 300) {
                continue;
            }

            foreach (array_keys($response->content) as $mediaType) {
                $found = $this->has($this->mediaSchema($response->getContent($mediaType)), $path);

                if ($found !== false) {
                    return $found;
                }

                $verdict = false;
            }
        }

        return $verdict;
    }

    /**
     * What carries a request field: the parameter of that name, and the schema of the field in each request body
     * media type (a reference into a component is followed; a field that is itself a reference is left out).
     *
     * @return list<Parameter|Type>
     */
    public function requestTargets(Operation $operation, string $field): array
    {
        $targets = [];

        foreach ($operation->parameters as $parameter) {
            $parameter = $this->resolve($parameter);

            if ($parameter instanceof Parameter && $parameter->name === $field) {
                $targets[] = $parameter;
            }
        }

        $body = $this->resolve($operation->requestBodyObject);

        if (! $body instanceof RequestBodyObject) {
            return $targets;
        }

        foreach (array_keys($body->content) as $mediaType) {
            $node = $this->locate($this->mediaSchema($body->getContent($mediaType)), $field === '' ? [] : explode('.', $field));

            if ($node !== null && ! in_array($node, $targets, true)) {
                $targets[] = $node;
            }
        }

        return $targets;
    }

    /**
     * @param  list<string>  $segments
     */
    private function locate(mixed $node, array $segments): ?Type
    {
        if ($segments === []) {
            return $node instanceof Type && ! $node instanceof Reference ? $node : null;
        }

        $type = $this->type($node);

        if ($type instanceof AnyOf || $type instanceof OneOf || $type instanceof AllOf) {
            foreach ($type->items as $member) {
                if ($found = $this->locate($member, $segments)) {
                    return $found;
                }
            }

            return null;
        }

        $segment = array_shift($segments);
        $items = 0;

        while (str_ends_with($segment, '[]')) {
            $segment = substr($segment, 0, -2);
            $items++;
        }

        if ($segment !== '') {
            if (! $type instanceof ObjectType || ! array_key_exists($segment, $type->properties)) {
                return null;
            }

            return $this->locate($type->properties[$segment], self::itemSteps($items, $segments));
        }

        if ($items === 0) {
            return $this->locate($node, $segments);
        }

        return $type instanceof ArrayType ? $this->locate($type->items, self::itemSteps($items - 1, $segments)) : null;
    }

    private function mediaSchema(mixed $media): mixed
    {
        $media = $this->resolve($media);

        return $media instanceof MediaType ? $media->schema : $media;
    }

    /**
     * @return bool|null null when part of the path runs through a schema that cannot be inspected
     */
    private function has(mixed $schema, string $path): ?bool
    {
        $segments = $path === '' ? [] : explode('.', $path);

        return $this->walk($schema, $segments);
    }

    /**
     * @param  list<string>  $segments
     */
    private function walk(mixed $node, array $segments): ?bool
    {
        $type = $this->type($node);

        if ($type === null) {
            return null;
        }

        if ($type instanceof AnyOf || $type instanceof OneOf || $type instanceof AllOf) {
            $verdict = false;

            foreach ($type->items as $member) {
                $found = $this->walk($member, $segments);

                if ($found === true) {
                    return true;
                }

                $verdict = $verdict === false && $found === false ? false : null;
            }

            return $verdict;
        }

        if ($segments === []) {
            return true;
        }

        $segment = array_shift($segments);
        $items = 0;

        while (str_ends_with($segment, '[]')) {
            $segment = substr($segment, 0, -2);
            $items++;
        }

        if ($segment !== '') {
            if (! $type instanceof ObjectType) {
                return $type instanceof ArrayType ? false : null;
            }

            if (! array_key_exists($segment, $type->properties)) {
                return false;
            }

            // Recurse, so a union property is entered member by member.
            return $this->walk($type->properties[$segment], self::itemSteps($items, $segments));
        }

        if ($items === 0) {
            return $this->walk($node, $segments);
        }

        if (! $type instanceof ArrayType) {
            return false;
        }

        return $this->walk($type->items, self::itemSteps($items - 1, $segments));
    }

    /**
     * @param  list<string>  $segments
     * @return list<string>
     */
    private static function itemSteps(int $items, array $segments): array
    {
        return $items > 0 ? [str_repeat('[]', $items), ...$segments] : $segments;
    }

    private function type(mixed $node): ?Type
    {
        for ($depth = 0; $depth < 16; $depth++) {
            $node = $this->resolve($node);

            if (! $node instanceof Schema) {
                break;
            }

            $node = $node->type;
        }

        return $node instanceof Type && ! $node instanceof Reference ? $node : null;
    }

    private function resolve(mixed $node, int $depth = 0): mixed
    {
        while ($node instanceof Reference && $depth++ < 16) {
            if ($node->uri !== null || $node->referenceType === null || $node->fullName === null) {
                return $node;
            }

            try {
                $node = $this->components->get($node);
            } catch (\Throwable) {
                return $node;
            }
        }

        return $node;
    }
}
