<?php

namespace Fnematov\ScrambleLaravelData\Support\ProNudge\Extensions;

use Fnematov\ScrambleLaravelData\Contracts\OperationTransformer;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\ProNudge\ProNudgeCollector;
use Fnematov\ScrambleLaravelData\Support\ProNudge\ProNudgeSignal;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\TypeWalker;

/** @internal */
class LaravelDataReturnTypeNudgeExtension implements OperationTransformer
{
    private const LARAVEL_DATA_CLASS = 'Spatie\LaravelData\Data';

    public function __construct(
        private ProNudgeCollector $collector,
    ) {}

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $returnType = $routeInfo->getActionType()?->getReturnType();

        if (! $returnType) {
            return;
        }

        $dataType = (new TypeWalker)->first(
            $returnType,
            fn ($type) => $type instanceof ObjectType
                && class_exists(self::LARAVEL_DATA_CLASS)
                && is_a($type->name, self::LARAVEL_DATA_CLASS, true),
        );

        if (! $dataType) {
            return;
        }

        $this->collector->record(ProNudgeSignal::LaravelDataReturn, $routeInfo);
    }
}
