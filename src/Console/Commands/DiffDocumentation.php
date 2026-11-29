<?php

namespace Fnematov\ScrambleLaravelData\Console\Commands;

use Fnematov\ScrambleLaravelData\Support\Diff\DiffException;
use Fnematov\ScrambleLaravelData\Support\Diff\OpenApiDiff;
use Illuminate\Console\Command;

/**
 * One line per finding: `removed <path>`, `agreed <path> — <ticket>: <reason>`, `unmatched <path> — …` and
 * `changed <path>: <old> → <new>` (a warning). Exit 0 when nothing was removed that was not agreed, 1 when
 * something was, 2 when a file is unreadable or an agreed line cannot be honoured.
 */
class DiffDocumentation extends Command
{
    protected $signature = 'scramble:diff
        {base : The baseline OpenAPI document (JSON)}
        {current : The current OpenAPI document (JSON)}
        {--agreed= : A file of agreed removals, one `<path> | <ticket> | <reason>` per line}
        {--agreed-base= : The same file as it is on the baseline\'s commit; its lines waive nothing}
    ';

    protected $description = 'List the breaking changes between two exported OpenAPI documents.';

    public function handle(): int
    {
        try {
            $result = (new OpenApiDiff($this->strings('append_only_paths'), $this->strings('prose_extensions'), $this->ticketPattern()))->compare(
                $this->read($this->argument('base')),
                $this->read($this->argument('current')),
                $this->lines($this->option('agreed')),
                $this->lines($this->option('agreed-base')),
            );
        } catch (DiffException $exception) {
            $this->getOutput()->writeln("scramble:diff: {$exception->getMessage()}");

            return 2;
        }

        foreach ($result->removed as $path) {
            $this->line('removed '.$path);
        }

        foreach ($result->agreed as $line) {
            $this->line('agreed '.$line);
        }

        foreach ($result->unmatched as $line) {
            $this->line('unmatched '.$line);
        }

        foreach ($result->changed as $line) {
            $this->line('changed '.$line);
        }

        return $result->breaking() ? self::FAILURE : self::SUCCESS;
    }

    private function read(mixed $file): string
    {
        $file = is_string($file) ? $file : '';
        $text = is_file($file) ? file_get_contents($file) : false;

        if ($text === false) {
            throw new DiffException("{$file} is missing or not a JSON object");
        }

        return $text;
    }

    /**
     * @return list<string>
     */
    private function lines(mixed $file): array
    {
        if (! is_string($file) || $file === '') {
            return [];
        }

        $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : false;

        if ($lines === false) {
            throw new DiffException("the agreed-removals list {$file} is unreadable");
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function strings(string $key): array
    {
        $values = config("scramble.diff.{$key}", []);

        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }

    private function ticketPattern(): string
    {
        $pattern = config('scramble.diff.ticket_pattern');

        return is_string($pattern) && $pattern !== '' ? $pattern : '/^\S+$/';
    }
}
