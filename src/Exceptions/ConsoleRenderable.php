<?php

namespace Fnematov\ScrambleLaravelData\Exceptions;

use Illuminate\Console\OutputStyle;

interface ConsoleRenderable
{
    public function renderInConsole(OutputStyle $outputStyle): void;
}
