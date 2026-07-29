<?php

use Fnematov\ScrambleLaravelData\Support\Type\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Type\StringType;
use Fnematov\ScrambleLaravelData\Support\Type\TypeWalker;
use Fnematov\ScrambleLaravelData\Support\Type\Union;

it('replaces a non-self referencing type in self referencing type', function () {
    $type = new Union([new IntegerType]);
    $type->types[] = $type;

    $replacedType = (new TypeWalker)->replace($type, fn ($t) => $t instanceof IntegerType ? new StringType : null);

    expect($replacedType->types[0])->toBeInstanceOf(StringType::class)
        ->and($replacedType->types[1])->toBe($replacedType);
});
