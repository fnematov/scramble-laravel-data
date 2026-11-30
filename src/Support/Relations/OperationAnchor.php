<?php

namespace Fnematov\ScrambleLaravelData\Support\Relations;

use Fnematov\ScrambleLaravelData\Support\Generator\Operation;

/**
 * Where a docs viewer opens an operation, per `scramble.renderer`. `href()` is the hash of the browser URL:
 * `#/operations/<operationId>` for Stoplight Elements (and any renderer it does not know), `#operations/<operationId>`
 * for Fabric, and Scalar's navigation id — `#tag/<tag slug>/<METHOD><path>` under the operation's first tag,
 * `#<METHOD><path>` untagged. `markdownHref()` is the link inside a description, where Elements wants its router
 * path `/operations/<operationId>`.
 */
final class OperationAnchor
{
    public const ELEMENTS = '#/operations/';

    public const FABRIC = '#operations/';

    public const ELEMENTS_MARKDOWN = '/operations/';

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

    /**
     * The link to the operation from Markdown in its description. Elements' hash router appends a `#/…` link to
     * the current hash, so it gets the bare router path.
     *
     * @param  ?Operation  $operation  the documented operation, when the id names one
     * @param  ?string  $path  its key under `paths` in the document, the server prefix left out
     */
    public function markdownHref(string $operationId, ?Operation $operation = null, ?string $path = null): string
    {
        return in_array($this->renderer, ['fabric', 'scalar'], true)
            ? $this->href($operationId, $operation, $path)
            : self::ELEMENTS_MARKDOWN.rawurlencode($operationId);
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
