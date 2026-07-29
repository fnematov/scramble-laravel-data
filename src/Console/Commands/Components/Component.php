<?php

namespace Fnematov\ScrambleLaravelData\Console\Commands\Components;

use Illuminate\Console\OutputStyle;

interface Component
{
    public function render(OutputStyle $style): void;
}
