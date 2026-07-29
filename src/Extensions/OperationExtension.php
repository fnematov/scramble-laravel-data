<?php

namespace Fnematov\ScrambleLaravelData\Extensions;

use Fnematov\ScrambleLaravelData\Contracts\OperationTransformer;
use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;

abstract class OperationExtension implements OperationTransformer
{
    public function __construct(
        protected Infer $infer,
        protected TypeTransformer $openApiTransformer,
        protected GeneratorConfig $config
    ) {}

    abstract public function handle(Operation $operation, RouteInfo $routeInfo);
}
