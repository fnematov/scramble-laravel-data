<?php

namespace Fnematov\ScrambleLaravelData\Tests\LaravelData\Fixtures\DocTypes;

use Spatie\LaravelData\Data;

enum Colour: string
{
    case Red = 'red';
    case Blue = 'blue';
}

class LeafData extends Data
{
    public function __construct(public string $name) {}
}

class InheritedParentData extends Data
{
    /** @var list<LeafData> */
    public array $leaves = [];
}
