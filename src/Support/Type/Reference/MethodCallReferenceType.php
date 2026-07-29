<?php

namespace Fnematov\ScrambleLaravelData\Support\Type\Reference;

use Fnematov\ScrambleLaravelData\Support\Type\Type;

class MethodCallReferenceType extends AbstractReferenceType
{
    public function __construct(
        public Type $callee,
        public string $methodName,
        /** @var Type[] $arguments */
        public array $arguments,
    ) {}

    public function nodes(): array
    {
        return ['callee', 'arguments'];
    }

    public function toString(): string
    {
        $argsTypes = implode(
            ', ',
            array_map(fn ($t) => $t->toString(), $this->arguments),
        );

        return "(#{$this->callee->toString()}).{$this->methodName}($argsTypes)";
    }
}
