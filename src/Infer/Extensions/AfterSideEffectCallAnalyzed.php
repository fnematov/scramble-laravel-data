<?php

namespace Fnematov\ScrambleLaravelData\Infer\Extensions;

use Fnematov\ScrambleLaravelData\Infer\Extensions\Event\SideEffectCallEvent;

interface AfterSideEffectCallAnalyzed extends InferExtension
{
    public function shouldHandle(SideEffectCallEvent $event): bool;

    public function afterSideEffectCallAnalyzed(SideEffectCallEvent $event);
}
