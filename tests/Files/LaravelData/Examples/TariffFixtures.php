<?php

namespace Fnematov\ScrambleLaravelData\Tests\Files\LaravelData\Examples;

use Fnematov\ScrambleLaravelData\Attributes\SchemaName;
use Spatie\LaravelData\Data;

class RoleData extends Data
{
    public function __construct(
        public string $name,
    ) {}
}

class TariffData extends Data
{
    public function __construct(
        public string $name,
        public RoleData $role,
    ) {}
}

#[SchemaName('Plan', input: 'NewPlan')]
class PlanData extends Data
{
    public function __construct(
        public string $name,
    ) {}
}

class TariffController
{
    public function store(TariffData $data): TariffData
    {
        return $data;
    }

    public function plan(PlanData $data): PlanData
    {
        return $data;
    }
}
