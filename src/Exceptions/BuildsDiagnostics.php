<?php

namespace Fnematov\ScrambleLaravelData\Exceptions;

use Fnematov\ScrambleLaravelData\Contracts\Diagnostics\Diagnostic;

interface BuildsDiagnostics
{
    public function toDiagnostic(): Diagnostic;
}
