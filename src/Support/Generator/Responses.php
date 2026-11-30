<?php

namespace Fnematov\ScrambleLaravelData\Support\Generator;

use Fnematov\ScrambleLaravelData\Exceptions\OpenApiReferenceTargetNotFoundException;
use Fnematov\ScrambleLaravelData\Support\Generator\Contracts\OpenApiSerializable;
use JsonSerializable;

class Responses implements JsonSerializable, OpenApiSerializable
{
    use WithExtensions;

    public function __construct(
        /** @var (Response|Reference)[] */
        public array $responses = []
    ) {}

    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    public function toArray(): mixed
    {
        return $this->serializeAs31();
    }

    public function serializeAs31(): mixed
    {
        return $this->serialize(fn (OpenApiSerializable $item) => $item->serializeAs31());
    }

    public function serializeAs32(): mixed
    {
        return $this->serialize(fn (OpenApiSerializable $item) => $item->serializeAs32());
    }

    /**
     * @param  callable(OpenApiSerializable): mixed  $serializeItem
     */
    private function serialize(callable $serializeItem): mixed
    {
        /** @var array<int|string, list<array{item: mixed, resolved: mixed}>> $byStatus */
        $byStatus = [];

        foreach ($this->responses as $response) {
            if ($response instanceof Response) {
                $serialized = $serializeItem($response);
                $byStatus[$response->code ?: 'default'][] = ['item' => $serialized, 'resolved' => $serialized];
            } elseif ($response instanceof Reference) {
                try {
                    $referencedResponse = $response->resolve();
                } catch (OpenApiReferenceTargetNotFoundException) {
                    // This catch is needed in case a reference target is removed from the document (when a
                    // reference is not used in the document for example). But all of this should not really be
                    // needed when `code` is not stored in the response due to the resolution
                    // will not be needed at all to resolve the code.
                    continue;
                }

                if (! $referencedResponse instanceof Response) {
                    continue;
                }

                $byStatus[$referencedResponse->code ?: 'default'][] = [
                    'item' => $serializeItem($response),
                    'resolved' => $serializeItem($referencedResponse),
                ];
            }
        }

        $responses = [];

        foreach ($byStatus as $status => $entries) {
            $responses[$status] = self::merge($entries);
        }

        return array_replace($responses, $this->extensionPropertiesToArray());
    }

    /**
     * OpenAPI keys responses by status, so several responses for one status become one: descriptions joined with
     * "or", each media type's schemas as `oneOf` (a schema they share listed once), headers, links and `x-*`
     * extensions of all, and the merged response components under `x-merged-responses`. Responses with the same content stay one.
     *
     * @param  list<array{item: mixed, resolved: mixed}>  $entries
     */
    private static function merge(array $entries): mixed
    {
        $unique = [];

        foreach ($entries as $entry) {
            $unique[(string) json_encode($entry['resolved'])] ??= $entry;
        }

        if (count($unique) === 1) {
            return reset($unique)['item'];
        }

        /** @var array<string, mixed> $merged */
        $merged = [];
        /** @var array<array-key, array<array-key, mixed>> $content */
        $content = [];
        $descriptions = [];
        $schemas = [];
        $references = [];
        /** @var array<string, mixed> $extensions */
        $extensions = [];

        foreach ($unique as $entry) {
            if (is_array($entry['item']) && is_string($entry['item']['$ref'] ?? null)) {
                $references[] = $entry['item']['$ref'];
            }

            $response = is_array($entry['resolved']) ? $entry['resolved'] : [];

            if (is_string($response['description'] ?? null) && $response['description'] !== '') {
                $descriptions[$response['description']] = true;
            }

            foreach (is_array($response['content'] ?? null) ? $response['content'] : [] as $mediaType => $media) {
                $media = is_array($media) ? $media : [];
                $content[$mediaType] ??= $media;

                if (array_key_exists('schema', $media)) {
                    $schemas[$mediaType][(string) json_encode($media['schema'])] = $media['schema'];
                }
            }

            foreach (['headers', 'links'] as $key) {
                if (is_array($response[$key] ?? null)) {
                    $merged[$key] = (is_array($merged[$key] ?? null) ? $merged[$key] : []) + $response[$key];
                }
            }

            foreach ($response as $key => $value) {
                if (is_string($key) && str_starts_with($key, 'x-')) {
                    $extensions[$key] = array_key_exists($key, $extensions)
                        ? self::mergeExtension($extensions[$key], $value)
                        : $value;
                }
            }
        }

        foreach ($schemas as $mediaType => $alternatives) {
            $content[$mediaType]['schema'] = count($alternatives) === 1
                ? reset($alternatives)
                : ['oneOf' => array_values($alternatives)];
        }

        if ($content) {
            $merged = ['content' => $content, ...$merged];
        }

        $merged = [...$merged, ...$extensions];

        // The merged response is inline; naming its components keeps them in the document.
        if ($references) {
            $merged['x-merged-responses'] = $references;
        }

        return array_filter(
            ['description' => implode(' or ', array_keys($descriptions)), ...$merged],
            fn ($value, $key) => $key === 'description' || $value !== [],
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * Lists join without repeats, maps keep every key (the first value wins), and a scalar keeps the first value.
     */
    private static function mergeExtension(mixed $first, mixed $next): mixed
    {
        if (! is_array($first) || ! is_array($next)) {
            return $first;
        }

        if (array_is_list($first) && array_is_list($next)) {
            $items = [];

            foreach ([...$first, ...$next] as $item) {
                $items[(string) json_encode($item)] ??= $item;
            }

            return array_values($items);
        }

        return $first + $next;
    }
}
