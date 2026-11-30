<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeManagers;

use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralBooleanType;
use Fnematov\ScrambleLaravelData\Support\Type\MixedType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\NewCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

class JsonApiResourceTypeManager
{
    use ManagesProperties;

    /**
     * All templates of JsonApiResource in order, including those inherited from JsonResource.
     * The order must match the templateTypes array built by AfterJson*DefinitionCreatedExtension.
     */
    const ORDERED_PROPERTY_TO_TEMPLATE_MAP = [
        'resource' => 'TResource',
        'additional' => 'TAdditional',
        'jsonApiLinks' => 'TJsonApiLinks',
        'jsonApiMeta' => 'TJsonApiMeta',
        'usesRequestQueryString' => 'TUsesRequestQueryString',
        'includesPreviouslyLoadedRelationships' => 'TIncludesPreviouslyLoadedRelationships',
        'loadedRelationshipsMap' => 'TLoadedRelationshipsMap',
        'loadedRelationshipIdentifiers' => 'TLoadedRelationshipIdentifiers',
    ];

    public function createType(
        string $name,
        Type $resource = new MixedType,
        Type $additional = new MixedType,
        Type $jsonApiLinks = new KeyedArrayType,
        Type $jsonApiMeta = new KeyedArrayType,
        Type $usesRequestQueryString = new LiteralBooleanType(true),
        Type $includesPreviouslyLoadedRelationships = new LiteralBooleanType(false),
        Type $loadedRelationshipsMap = new MixedType,
        Type $loadedRelationshipIdentifiers = new KeyedArrayType,
    ): Generic {
        return new Generic($name, [
            /* TResource */ $resource,
            /* TAdditional */ $additional,
            /* TJsonApiLinks */ $jsonApiLinks,
            /* TJsonApiMeta */ $jsonApiMeta,
            /* TUsesRequestQueryString */ $usesRequestQueryString,
            /* TIncludesPreviouslyLoadedRelationships */ $includesPreviouslyLoadedRelationships,
            /* TLoadedRelationshipsMap */ $loadedRelationshipsMap,
            /* TLoadedRelationshipIdentifiers */ $loadedRelationshipIdentifiers,
        ]);
    }

    public function normalizeType(ObjectType $type): Generic
    {
        if ($type instanceof Generic) {
            return $type;
        }

        $inferredCreationType = ReferenceTypeResolver::getInstance()
            ->resolve(
                new GlobalScope,
                new NewCallReferenceType($type->name, []),
            );

        if ($inferredCreationType instanceof Generic) {
            return $inferredCreationType;
        }

        return $this->createType(name: $type->name);
    }
}
