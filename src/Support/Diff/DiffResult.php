<?php

namespace Fnematov\ScrambleLaravelData\Support\Diff;

final class DiffResult
{
    /**
     * @param  list<string>  $removed  paths lost with no agreed line
     * @param  list<string>  $agreed  `<path> — <ticket>: <reason>` for each removal an agreed line names
     * @param  list<string>  $unmatched  agreed lines this change adds that name no removal
     * @param  list<string>  $changed  `<path>: <old> → <new>` for a changed `type` or `format`
     */
    public function __construct(
        public readonly array $removed,
        public readonly array $agreed,
        public readonly array $unmatched,
        public readonly array $changed,
    ) {}

    public function breaking(): bool
    {
        return $this->removed !== [];
    }
}
