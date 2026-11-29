<?php

namespace Fnematov\ScrambleLaravelData\Support\Generator\Combined;

use Fnematov\ScrambleLaravelData\Support\Generator\Contracts\OpenApiSerializable;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type;

class OneOf extends Type
{
    /** @var Type[] */
    public array $items = [];

    public function __construct()
    {
        parent::__construct('oneOf');
    }

    public function clone(): static
    {
        $clone = parent::clone();
        $clone->items = array_map(fn (Type $item) => $item->clone(), $clone->items);

        return $clone;
    }

    /**
     * @param  Type[]  $items
     * @return $this
     */
    public function setItems(array $items): self
    {
        $this->items = $items;

        return $this;
    }

    public function serializeAs31(): mixed
    {
        return $this->serialize((array) parent::serializeAs31(), fn (OpenApiSerializable $item) => $item->serializeAs31());
    }

    public function serializeAs32(): mixed
    {
        return $this->serialize((array) parent::serializeAs32(), fn (OpenApiSerializable $item) => $item->serializeAs32());
    }

    /**
     * @param  array<mixed>  $parentArray
     * @param  callable(OpenApiSerializable): mixed  $serializeItem
     * @return array<mixed>
     */
    private function serialize(array $parentArray, callable $serializeItem): array
    {
        unset($parentArray['type']);

        return ['oneOf' => array_map($serializeItem, $this->items), ...$parentArray];
    }
}
