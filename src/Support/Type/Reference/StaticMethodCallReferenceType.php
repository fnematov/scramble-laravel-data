<?php

namespace Fnematov\ScrambleLaravelData\Support\Type\Reference;

use Fnematov\ScrambleLaravelData\Support\Type\Type;

class StaticMethodCallReferenceType extends AbstractReferenceType
{
    public function __construct(
        public string|Type $callee,
        public string $methodName,
        /** @var Type[] $arguments */
        public array $arguments,
    ) {}

    public function nodes(): array
    {
        return ['arguments'];
    }

    public function toString(): string
    {
        $argsTypes = implode(
            ', ',
            array_map(fn ($t) => $t->toString(), $this->arguments),
        );

        $calleeType = is_string($this->callee) ? $this->callee : $this->callee->toString();

        return "(#{$calleeType})::{$this->methodName}($argsTypes)";
    }
}
