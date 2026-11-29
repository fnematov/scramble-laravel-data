<?php

namespace Fnematov\ScrambleLaravelData\Support\Relations;

/**
 * The `x-relations` of an operation as Markdown, linking each operation by the viewer's anchor: `#/operations/<id>`
 * for Stoplight Elements, `#operations/<id>` for Fabric.
 */
class RelationsMarkdown
{
    public const ELEMENTS_ANCHOR = '#/operations/';

    public const FABRIC_ANCHOR = '#operations/';

    /**
     * @param  array<string, list<array<string, mixed>>>  $relations
     */
    public static function render(array $relations, string $anchor = self::ELEMENTS_ANCHOR): string
    {
        $link = fn (mixed $operationId) => self::link($operationId, $anchor);
        $sections = [];

        if ($lines = array_map(fn (array $item) => self::input($item, $link), $relations['input_from'] ?? [])) {
            $sections[] = self::section('Input from', $lines);
        }

        if ($lines = array_map(fn (array $item) => '- '.$link($item['operationId'] ?? null).' — `'.self::text($item['field'] ?? null).'`', $relations['used_by'] ?? [])) {
            $sections[] = self::section('Used by', $lines);
        }

        foreach (['next' => 'Next', 'before' => 'Before'] as $key => $title) {
            if ($lines = array_map(fn (array $item) => '- '.$link($item['operationId'] ?? null).(isset($item['why']) ? ' — '.self::text($item['why']) : ''), $relations[$key] ?? [])) {
                $sections[] = self::section($title, $lines);
            }
        }

        return implode("\n\n", $sections);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  callable(mixed): string  $link
     */
    private static function input(array $item, callable $link): string
    {
        $field = self::text($item['field'] ?? null);
        $line = isset($item['user_input'])
            ? '- `'.$field.'` — user input'
            : '- `'.$field.'` ← '.$link($item['operationId'] ?? null).' `'.self::text($item['path'] ?? null).'`';

        if (isset($item['inferred'])) {
            $line .= ' (inferred)';
        }

        return isset($item['note']) ? $line.' — '.self::text($item['note']) : $line;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function link(mixed $operationId, string $anchor): string
    {
        $id = is_string($operationId) ? $operationId : '';

        return '[`'.$id.'`]('.$anchor.rawurlencode($id).')';
    }

    /**
     * @param  list<string>  $lines
     */
    private static function section(string $title, array $lines): string
    {
        return "**{$title}**\n\n".implode("\n", $lines);
    }
}
