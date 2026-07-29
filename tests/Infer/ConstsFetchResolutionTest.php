<?php

namespace Fnematov\ScrambleLaravelData\Tests\Infer;

use Fnematov\ScrambleLaravelData\Tests\Infer\stubs\ResponseTrait;

class Bar_Consts
{
    use ResponseTrait;
}

it('infers a return type of trait method', function () {
    $type = getStatementType('(new \Fnematov\ScrambleLaravelData\Tests\Infer\Bar_Consts)->foo()');

    expect($type->toString())->toBe('int(100)');
});
