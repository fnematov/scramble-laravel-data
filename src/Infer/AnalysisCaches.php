<?php

namespace Fnematov\ScrambleLaravelData\Infer;

use Fnematov\ScrambleLaravelData\Infer\Reflector\ClassReflector;
use Fnematov\ScrambleLaravelData\Infer\Reflector\MethodReflector;
use Fnematov\ScrambleLaravelData\Infer\Reflector\PropertyReflector;
use Fnematov\ScrambleLaravelData\Infer\Services\FileNameResolver;
use Fnematov\ScrambleLaravelData\OpenApiVisitor\SchemaEnforceVisitor;
use Fnematov\ScrambleLaravelData\Support\Helpers\JsonResourceHelper;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\FacadeStaticMethodReturnTypeExtension;

/**
 * The static caches the analysis fills: reflectors holding parsed AST, name contexts, resolved resource models.
 * They outlive the container, so a long-lived process (a queue worker, an Octane worker, a test suite) would keep
 * every generation's analysis. A generation flushes them when it starts and when it ends.
 */
final class AnalysisCaches
{
    public static function flush(): void
    {
        ClassReflector::flushCache();
        MethodReflector::flushCache();
        PropertyReflector::flushCache();
        FileNameResolver::$nameContextCache = [];
        JsonResourceHelper::$jsonResourcesModelTypesCache = [];
        FacadeStaticMethodReturnTypeExtension::flushCache();
        SchemaEnforceVisitor::flushHandledReferences();
        Context::reset();
    }
}
