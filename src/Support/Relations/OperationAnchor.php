<?php

namespace Fnematov\ScrambleLaravelData\Support\Relations;

use Fnematov\ScrambleLaravelData\Support\Generator\Operation;

/**
 * The hash a docs viewer opens an operation under, per `scramble.renderer`: `#/operations/<operationId>` for
 * Stoplight Elements (and any renderer it does not know), `#operations/<operationId>` for Fabric, and Scalar's
 * navigation id — `#tag/<tag slug>/<METHOD><path>` under the operation's first tag, `#<METHOD><path>` untagged.
 */
final class OperationAnchor
{
    public const ELEMENTS = '#/operations/';

    public const FABRIC = '#operations/';

    public function __construct(private readonly string $renderer) {}

    public static function for(mixed $renderer): self
    {
        return new self(is_string($renderer) ? $renderer : 'elements');
    }

    /**
     * @param  ?Operation  $operation  the documented operation, when the id names one
     * @param  ?string  $path  its key under `paths` in the document, the server prefix left out
     */
    public function href(string $operationId, ?Operation $operation = null, ?string $path = null): string
    {
        return match ($this->renderer) {
            'fabric' => self::FABRIC.rawurlencode($operationId),
            'scalar' => $operation ? self::scalar($operation, $path ?? $operation->path) : '#'.rawurlencode($operationId),
            default => self::ELEMENTS.rawurlencode($operationId),
        };
    }

    private static function scalar(Operation $operation, string $path): string
    {
        $path = '/'.ltrim($path, '/');
        $id = strtoupper($operation->method).implode('/', array_map(rawurlencode(...), explode('/', $path)));
        $tag = $operation->tags[0] ?? null;

        return is_string($tag) && ($slug = self::slug($tag)) !== '' ? "#tag/{$slug}/{$id}" : "#{$id}";
    }

    /**
     * Scalar's slugify: lower case, only letters, marks, digits, spaces, `_` and `-` kept, runs of spaces, `_`
     * and `-` joined into one `-`, no leading or trailing `-`.
     */
    private static function slug(string $tag): string
    {
        $slug = mb_strtolower(trim(mb_substr($tag, 0, 255)));
        $slug = (string) preg_replace('/[^\p{L}\p{M}\p{N}\s_-]/u', '', $slug);
        $slug = (string) preg_replace('/[\s_-]+/u', '-', $slug);

        return trim($slug, '-');
    }
}
