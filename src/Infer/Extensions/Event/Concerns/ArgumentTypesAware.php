<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions\Event\Concerns;

use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;

trait ArgumentTypesAware
{
    public function getArg(string $name, int $position, Type $default = new UnknownType): Type
    {
        return $this->arguments->get($name, $position, $default) ?: $default;
    }
}
