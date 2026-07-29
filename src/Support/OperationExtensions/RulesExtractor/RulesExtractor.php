<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions\RulesExtractor;

use Fnematov\ScrambleLaravelData\Support\RouteInfo;

interface RulesExtractor
{
    public function shouldHandle(): bool;

    public function extract(RouteInfo $routeInfo): ParametersExtractionResult;
}
