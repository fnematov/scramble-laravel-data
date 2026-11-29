<?php

namespace Fnematov\ScrambleLaravelData\Support\Relations;

/**
 * Whether a serialised document carries any `x-relations`, so the viewer renders its relations panel only then.
 */
class RelationsPanel
{
    public static function present(mixed $spec): bool
    {
        $paths = is_array($spec) ? ($spec['paths'] ?? []) : [];

        foreach (is_array($paths) ? $paths : [] as $pathItem) {
            foreach (is_array($pathItem) ? $pathItem : [] as $operation) {
                if (is_array($operation) && ! empty($operation['x-relations'])) {
                    return true;
                }
            }
        }

        return false;
    }
}
