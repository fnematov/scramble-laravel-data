<?php

namespace Fnematov\ScrambleLaravelData\Diagnostics;

enum DiagnosticSeverity: string
{
    case Error = 'error';
    case Warning = 'warning';
}
