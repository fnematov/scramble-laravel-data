<?php

namespace Fnematov\ScrambleLaravelData\Infer\Contracts;

use Countable;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;

interface ArgumentTypeBag extends Countable
{
    public function get(string $name, int $position, ?Type $default = new UnknownType): ?Type;

    /** @return array<array-key, Type> */
    public function all(): array;

    /**
     * @param  callable(Type, string|int): Type  $cb
     */
    public function map(callable $cb): self;
}
