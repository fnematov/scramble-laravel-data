<?php

namespace Fnematov\ScrambleLaravelData\Contracts;

use Fnematov\ScrambleLaravelData\Configuration\SecurityDocumentationContext;
use Fnematov\ScrambleLaravelData\GeneratorConfig;

interface SecurityDocumentationStrategy
{
    public function configure(SecurityDocumentationContext $context): GeneratorConfig;
}
