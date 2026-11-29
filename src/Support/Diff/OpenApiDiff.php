<?php

namespace Fnematov\ScrambleLaravelData\Support\Diff;

use stdClass;

/**
 * What a current OpenAPI document lost against a baseline: every JSON path of the baseline the current one no
 * longer has (a route, a method, a field, an enum value, a parameter), named by its outermost removed path.
 *
 * Prose is not a path (a string `description` or `summary`, any `example`/`examples` outside `properties`), nor is
 * a scalar value. A `type` or `format` keyword (one not naming a field) is compared by value — a type list as a
 * set — and reported as changed while the schema holding it survives. An array element is named by what it is,
 * never by its position: a scalar by its value, a parameter by `in` and `name`, else by `$ref`, `name` or `url`.
 *
 * `required` counts only where a response can carry it: a `required` under a request body or a parameter, or in a
 * component schema only request bodies reach, may be dropped; a response header's `required: true` may not.
 *
 * An operation's response that is a `$ref` to `components.responses.<name>` is read as that component's body in both
 * documents, so a referenced response and the inline one that replaces it when a second response joins its status
 * have the same paths: a list such as `x-error-codes` is compared element by element, a reference turned inline is
 * not a removal. Extensions named in `$proseExtensions` are prose too (endpoint documentation, say).
 *
 * @phpstan-type Found array{paths: array<string, ?string>, required: array<string, ?string>, refs: array<string, list<string>>, types: array<string, array{owner: string, value: string}>}
 * @phpstan-type Agreed array{path: string, ticket: string, reason: string}
 */
class OpenApiDiff
{
    /**
     * @param  list<string>  $appendOnlyPaths  paths an agreed line may never name, nor anything beneath them
     * @param  list<string>  $proseExtensions  `x-*` keys read as prose, not as paths, outside `properties`
     * @param  string  $ticketPattern  what an agreed line's ticket must match
     */
    public function __construct(
        private array $appendOnlyPaths = [],
        private array $proseExtensions = [],
        private string $ticketPattern = '/^\S+$/',
    ) {}

    /**
     * @param  list<string>  $agreedLines  `<path> | <ticket> | <reason>` lines of the agreed-removals list
     * @param  list<string>  $agreedOnBase  the same list on the baseline's commit: its lines waive nothing
     */
    public function compare(string $baselineJson, string $currentJson, array $agreedLines = [], array $agreedOnBase = []): DiffResult
    {
        $baseline = $this->document($baselineJson, 'the baseline');
        $current = $this->document($currentJson, 'the current document');
        $agreed = $this->agreedRemovals($agreedLines, $agreedOnBase);

        $removedPaths = array_diff_key($baseline['paths'], $current['paths']);
        $removed = $accepted = $unmatched = [];
        $used = [];

        foreach ($removedPaths as $path => $parent) {
            if (($parent !== null && array_key_exists($parent, $removedPaths)) || $this->onlyRequestsRequire($baseline, $path)) {
                continue;
            }

            foreach ($agreed as $index => $entry) {
                if ($path === $entry['path'] || str_starts_with($path, $entry['path'].'.') || str_starts_with($path, $entry['path'].'[')) {
                    $accepted[] = $path.' — '.$entry['ticket'].': '.$entry['reason'];
                    $used[$index] = true;

                    continue 2;
                }
            }

            $removed[] = $path;
        }

        foreach ($agreed as $index => $entry) {
            if (! isset($used[$index])) {
                $unmatched[] = $entry['path'].' — '.$entry['ticket'].': '.$entry['reason'];
            }
        }

        return new DiffResult(
            removed: $removed,
            agreed: $accepted,
            unmatched: $unmatched,
            changed: $this->changedTypes($baseline['types'], $current['types'], $baseline['paths'], $current['paths']),
        );
    }

    /**
     * @return Found
     */
    private function document(string $json, string $label): array
    {
        $document = json_decode($json, false);

        if (! $document instanceof stdClass) {
            throw new DiffException("{$label} is missing or not a JSON object");
        }

        $this->inlineResponseReferences($document);

        $found = ['paths' => [], 'required' => [], 'refs' => [], 'types' => []];
        $this->collect($document, '', null, null, $found);

        return $found;
    }

    private function inlineResponseReferences(stdClass $document): void
    {
        $components = $document->components->responses ?? null;
        $paths = $document->paths ?? null;

        if (! $components instanceof stdClass || ! $paths instanceof stdClass) {
            return;
        }

        foreach (get_object_vars($paths) as $item) {
            foreach ($item instanceof stdClass ? get_object_vars($item) : [] as $operation) {
                $responses = $operation instanceof stdClass ? ($operation->responses ?? null) : null;

                foreach ($responses instanceof stdClass ? get_object_vars($responses) : [] as $status => $response) {
                    $target = $response instanceof stdClass && count(get_object_vars($response)) === 1 && is_string($response->{'$ref'} ?? null)
                        && preg_match('~^#/components/responses/(.+)$~', $response->{'$ref'}, $match) === 1
                        ? strtr($match[1], ['~1' => '/', '~0' => '~'])
                        : null;

                    if ($target !== null && ($components->{$target} ?? null) instanceof stdClass) {
                        $responses->{$status} = json_decode((string) json_encode($components->{$target}), false);
                    }
                }
            }
        }
    }

    /**
     * The context is where a node sits: `request`, `response`, `schema:<Name>`, or null while not yet known.
     *
     * @param  Found  $found
     */
    private function collect(mixed $node, string $at, ?string $key, ?string $context, array &$found): void
    {
        if ($node instanceof stdClass) {
            foreach (get_object_vars($node) as $name => $child) {
                $name = (string) $name;

                if ($this->isProse($name, $child, $key)) {
                    continue;
                }

                $path = $at === '' ? $this->segment($name) : $at.'.'.$this->segment($name);

                if (in_array($name, ['type', 'format'], true) && $key !== 'properties') {
                    $found['types'][$path] = ['owner' => $at, 'value' => $this->typeValue($child)];

                    continue;
                }

                $inner = $context ?? match (true) {
                    $at === 'components.schemas' => 'schema:'.$name,
                    in_array($name, ['requestBody', 'requestBodies', 'parameters'], true) => 'request',
                    in_array($name, ['responses', 'headers'], true) => 'response',
                    default => null,
                };
                $found['paths'][$path] = $at === '' ? null : $at;

                if ($name === '$ref' && is_string($child) && $inner !== null && preg_match('~^#/components/schemas/(.+)$~', $child, $target) === 1) {
                    $found['refs'][$inner][] = strtr($target[1], ['~1' => '/', '~0' => '~']);
                }

                if ($name === 'required' && (is_array($child) || is_bool($child)) && $key !== 'properties') {
                    $found['required'][$path] = $inner;
                }

                $this->collect($child, $path, $name, $inner, $found);
            }

            return;
        }

        if (is_array($node)) {
            foreach ($node as $child) {
                $path = $at.'['.$this->identity($child).']';
                $found['paths'][$path] = $at;

                if (array_key_exists($at, $found['required'])) {
                    $found['required'][$path] = $found['required'][$at];
                }

                $this->collect($child, $path, $key, $context, $found);
            }
        }
    }

    private function isProse(string $name, mixed $value, ?string $container): bool
    {
        return match ($name) {
            'description', 'summary' => is_string($value),
            'example', 'examples' => $container !== 'properties',
            default => $container !== 'properties' && in_array($name, $this->proseExtensions, true),
        };
    }

    private function segment(string $name): string
    {
        return preg_match('/^[A-Za-z0-9_$-]+$/', $name) === 1 ? $name : $this->encode($name);
    }

    private function identity(mixed $element): string
    {
        if (! $element instanceof stdClass) {
            return is_array($element) ? '*' : '='.$this->encode($element);
        }

        if (is_string($element->in ?? null) && is_string($element->name ?? null)) {
            return 'in='.$this->encode($element->in).',name='.$this->encode($element->name);
        }

        foreach (['$ref', 'name', 'url'] as $name) {
            if (is_string($element->{$name} ?? null)) {
                return $name.'='.$this->encode($element->{$name});
            }
        }

        return '*';
    }

    private function encode(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private function typeValue(mixed $value): string
    {
        if (is_array($value)) {
            $members = array_map($this->encode(...), $value);
            sort($members, SORT_STRING);

            return '['.implode(',', $members).']';
        }

        return $this->encode($value);
    }

    /**
     * @param  array<string, array{owner: string, value: string}>  $before
     * @param  array<string, array{owner: string, value: string}>  $after
     * @param  array<string, ?string>  $beforePaths
     * @param  array<string, ?string>  $afterPaths
     * @return list<string>
     */
    private function changedTypes(array $before, array $after, array $beforePaths, array $afterPaths): array
    {
        $survives = static fn (string $owner, array $paths): bool => $owner === '' || array_key_exists($owner, $paths);
        $changed = [];

        foreach ($before as $path => $type) {
            if ($survives($type['owner'], $afterPaths) && ($after[$path]['value'] ?? null) !== $type['value']) {
                $changed[] = $path.': '.$type['value'].' → '.($after[$path]['value'] ?? '(none)');
            }
        }

        foreach ($after as $path => $type) {
            if (! isset($before[$path]) && $type['owner'] !== '' && array_key_exists($type['owner'], $beforePaths)) {
                $changed[] = $path.': (none) → '.$type['value'];
            }
        }

        return $changed;
    }

    /**
     * @param  array<string, list<string>>  $refs
     * @return array<string, true>
     */
    private function reachable(array $refs, string $root): array
    {
        $seen = [];
        $queue = $refs[$root] ?? [];

        while ($queue !== []) {
            $schema = array_pop($queue);

            if (! isset($seen[$schema])) {
                $seen[$schema] = true;
                array_push($queue, ...($refs['schema:'.$schema] ?? []));
            }
        }

        return $seen;
    }

    /**
     * @param  Found  $document
     */
    private function onlyRequestsRequire(array $document, string $path): bool
    {
        if (! array_key_exists($path, $document['required'])) {
            return false;
        }

        $context = $document['required'][$path];

        if ($context === 'request') {
            return true;
        }

        if ($context === null || ! str_starts_with($context, 'schema:')) {
            return false;
        }

        $schema = substr($context, strlen('schema:'));

        return isset($this->reachable($document['refs'], 'request')[$schema])
            && ! isset($this->reachable($document['refs'], 'response')[$schema]);
    }

    /**
     * The object keys a printed path names, array elements left out; null when it is not one.
     *
     * @return non-empty-list<string>|null
     */
    public static function pathKeys(string $path): ?array
    {
        $key = '([A-Za-z0-9_$-]+|"(?:[^"\\\\]|\\\\.)*")';
        $keys = [];
        $offset = 0;

        while ($offset < strlen($path)) {
            $token = $offset === 0 ? '/\G'.$key.'/' : '/\G(?:\.'.$key.'|\[(?:[^\]"]|"(?:[^"\\\\]|\\\\.)*")*\])/';

            if (preg_match($token, $path, $match, 0, $offset) !== 1) {
                return null;
            }

            if (($match[1] ?? '') !== '') {
                $decoded = str_starts_with($match[1], '"') ? json_decode($match[1]) : $match[1];
                $keys[] = is_string($decoded) ? $decoded : $match[1];
            }

            $offset += strlen($match[0]);
        }

        return $keys === [] ? null : $keys;
    }

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $onBase
     * @return list<Agreed>
     */
    private function agreedRemovals(array $lines, array $onBase): array
    {
        $base = array_flip($this->meaningful($onBase));
        $agreed = [];

        foreach ($this->meaningful($lines) as $number => $line) {
            if (isset($base[$line])) {
                continue;
            }

            $fields = array_map(trim(...), explode('|', $line));

            if (count($fields) !== 3 || in_array('', $fields, true) || preg_match($this->ticketPattern, $fields[1]) !== 1) {
                throw new DiffException("agreed-removals list malformed: line {$number} is not `<path> | <ticket> | <reason>`");
            }

            $keys = self::pathKeys($fields[0]);

            if ($keys === null) {
                throw new DiffException("agreed-removals list malformed: line {$number} names `{$fields[0]}`, which is not a path the diff prints");
            }

            if (! (($keys[0] === 'paths' && count($keys) >= 2) || ($keys[0] === 'components' && count($keys) >= 3))) {
                throw new DiffException("agreed-removals list malformed: line {$number} names `{$fields[0]}`, above paths.<route> or components.<kind>.<Name>");
            }

            foreach ($this->appendOnlyPaths as $appendOnly) {
                $guarded = self::pathKeys($appendOnly) ?? [];

                if ($guarded !== [] && array_slice($keys, 0, count($guarded)) === $guarded) {
                    throw new DiffException("agreed-removals list malformed: line {$number} names `{$fields[0]}`: {$appendOnly} is append-only, a removed entry is restored, never agreed");
                }
            }

            $agreed[] = ['path' => $fields[0], 'ticket' => $fields[1], 'reason' => $fields[2]];
        }

        return $agreed;
    }

    /**
     * @param  list<string>  $lines
     * @return array<int, string> the non-empty, non-comment lines, trimmed, by line number
     */
    private function meaningful(array $lines): array
    {
        $kept = [];

        foreach ($lines as $index => $line) {
            $line = trim($line);

            if ($line !== '' && ! str_starts_with($line, '#')) {
                $kept[$index + 1] = $line;
            }
        }

        return $kept;
    }
}
