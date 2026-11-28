<?php

namespace Fnematov\ScrambleLaravelData\Tests\Files\LaravelData\Billing;

use Spatie\LaravelData\Data;

class AddressData extends Data
{
    public function __construct(
        public string $iban,
    ) {}
}
