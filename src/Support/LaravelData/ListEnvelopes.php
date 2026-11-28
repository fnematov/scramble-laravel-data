<?php

namespace Fnematov\ScrambleLaravelData\Support\LaravelData;

use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\GenericClassStringType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;

/**
 * An application's own list response class, declared in `scramble.laravel_data.list_envelopes`:
 *
 *     ListResponse::class => [
 *         'factory' => 'of',          // static method naming the item class
 *         'data_arg' => 0,            // position of its class-string argument
 *         'items_key' => 'data',
 *         'meta_key' => 'meta',       // null for no meta object
 *         'meta' => ['total' => 'int', 'next_cursor' => '?string', 'tags' => 'string[]', 'totals' => '?template:1'],
 *     ]
 *
 * The item class is the first template type, from the factory call or a `@return ListResponse<Item>` annotation;
 * a `template:N` meta value is the N-th template type.
 *
 * @phpstan-type Envelope array{factory: string, data_arg: int, items_key: string, meta_key: ?string, meta: array<string, string>}
 */
class ListEnvelopes
{
    /**
     * @return Envelope|null
     */
    public static function for(string $className): ?array
    {
        $envelopes = config('scramble.laravel_data.list_envelopes', []);

        foreach (is_array($envelopes) ? $envelopes : [] as $envelopeClass => $envelope) {
            if (is_string($envelopeClass) && is_array($envelope) && is_a($className, $envelopeClass, true)) {
                return [
                    'factory' => is_string($envelope['factory'] ?? null) ? $envelope['factory'] : 'of',
                    'data_arg' => is_int($envelope['data_arg'] ?? null) ? $envelope['data_arg'] : 0,
                    'items_key' => is_string($envelope['items_key'] ?? null) ? $envelope['items_key'] : 'data',
                    'meta_key' => array_key_exists('meta_key', $envelope) && ! is_string($envelope['meta_key']) ? null : ($envelope['meta_key'] ?? 'meta'),
                    'meta' => array_filter(is_array($envelope['meta'] ?? null) ? $envelope['meta'] : [], 'is_string'),
                ];
            }
        }

        return null;
    }

    /**
     * The class names a list type carries, in template order.
     *
     * @return list<?string>
     */
    public static function templateClasses(Type $type): array
    {
        if (! $type instanceof Generic) {
            return [];
        }

        return array_map(function (Type $template) {
            $candidate = $template instanceof GenericClassStringType ? $template->type : $template;

            return $candidate instanceof ObjectType && class_exists($candidate->name) ? $candidate->name : null;
        }, array_values($type->templateTypes));
    }
}
