<?php

namespace Fnematov\ScrambleLaravelData\Reflection;

use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;

class JsonApiRelationship
{
    public function __construct(
        public readonly string $name,
        public readonly ObjectType $resourceType,
        public readonly bool $isCollection,
        public readonly ?PhpDocNode $phpDoc = null,
    ) {}
}
