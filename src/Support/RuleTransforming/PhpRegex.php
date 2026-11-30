<?php

namespace Fnematov\ScrambleLaravelData\Support\RuleTransforming;

/**
 * A PHP (PCRE) regex as an OpenAPI pattern, which is ECMA-262: the delimiters (any PHP accepts) and the
 * modifiers are stripped, `\A` / `\z` become `^` / `$`. What cannot be carried over is named, so the caller
 * can warn: a construct ECMA-262 lacks leaves no pattern; a modifier other than `u` is dropped.
 */
final class PhpRegex
{
    private const UNSUPPORTED = [
        '(?<=', '(?<!', // lookbehind
        '(?(', // conditional
        '(*', // backtracking verbs
        '(?>', // atomic group
    ];

    private const BRACKETS = ['(' => ')', '{' => '}', '[' => ']', '<' => '>'];

    /**
     * @return array{pattern: string|null, problem: string|null}
     */
    public static function toPattern(string $regex): array
    {
        $parts = self::split($regex);

        if ($parts === null) {
            return ['pattern' => null, 'problem' => "the regex {$regex} has no PHP delimiters; the pattern is left out"];
        }

        [$body, $modifiers] = $parts;

        foreach (self::UNSUPPORTED as $token) {
            if (str_contains($body, $token)) {
                return ['pattern' => null, 'problem' => "the regex {$regex} uses `{$token}`, which an OpenAPI (ECMA-262) pattern cannot express; the pattern is left out"];
            }
        }

        if (preg_match('/\(\?[imsxUJn-]+\)/', $body, $inline)) {
            return ['pattern' => null, 'problem' => "the regex {$regex} uses the inline modifier `{$inline[0]}`, which an OpenAPI (ECMA-262) pattern cannot express; the pattern is left out"];
        }

        $pattern = strtr($body, ['\A' => '^', '\z' => '$']);
        $dropped = str_replace('u', '', $modifiers);

        if ($dropped === '') {
            return ['pattern' => $pattern, 'problem' => null];
        }

        $flags = array_values(array_unique(str_split($dropped)));
        [$noun, $verb] = count($flags) === 1 ? ['flag', 'is'] : ['flags', 'are'];
        $listed = implode(', ', array_map(fn (string $flag) => "`{$flag}`", $flags));

        return [
            'pattern' => $pattern,
            'problem' => "the PHP regex {$noun} {$listed} of {$regex} cannot be expressed in an OpenAPI pattern and {$verb} dropped, so the documented pattern is stricter or looser than the rule",
        ];
    }

    /**
     * @return array{string, string}|null the body and the modifiers
     */
    private static function split(string $regex): ?array
    {
        if (strlen($regex) < 2 || ctype_alnum($regex[0]) || ctype_space($regex[0]) || $regex[0] === '\\') {
            return null;
        }

        $closing = self::BRACKETS[$regex[0]] ?? $regex[0];
        $end = strrpos($regex, $closing);

        if ($end === false || $end === 0) {
            return null;
        }

        $modifiers = substr($regex, $end + 1);

        if ($modifiers !== '' && ! preg_match('/^[a-zA-Z]+$/', $modifiers)) {
            return null;
        }

        return [substr($regex, 1, $end - 1), $modifiers];
    }
}
