<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeManagers;

use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

trait ManagesProperties
{
    public function getPropertyType(Generic $type, string $propertyName): ?Type
    {
        $indexOfPropertyTemplateTypeInGeneric = array_search(self::ORDERED_PROPERTY_TO_TEMPLATE_MAP[$propertyName] ?? null, array_values(self::ORDERED_PROPERTY_TO_TEMPLATE_MAP));

        if ($indexOfPropertyTemplateTypeInGeneric === false) {
            return null;
        }

        return $type->templateTypes[$indexOfPropertyTemplateTypeInGeneric] ?? null;
    }

    /**
     * @param  Type[]  $propertiesTypes
     */
    public function setPropertiesTypes(Generic $type, array $propertiesTypes): Generic
    {
        foreach ($propertiesTypes as $propertyName => $propertyType) {
            $indexOfPropertyTemplateTypeInGeneric = array_search(self::ORDERED_PROPERTY_TO_TEMPLATE_MAP[$propertyName] ?? null, array_values(self::ORDERED_PROPERTY_TO_TEMPLATE_MAP));

            if ($indexOfPropertyTemplateTypeInGeneric === false) {
                continue;
            }

            $type->templateTypes[$indexOfPropertyTemplateTypeInGeneric] = $propertyType;
        }

        return $type;
    }
}
