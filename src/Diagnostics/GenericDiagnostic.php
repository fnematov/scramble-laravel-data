<?php

namespace Fnematov\ScrambleLaravelData\Diagnostics;

class GenericDiagnostic extends AbstractDiagnostic
{
    public function code(): string
    {
        return 'GEN001';
    }
}
