<?php

namespace Fnematov\ScrambleLaravelData;

use Fnematov\ScrambleLaravelData\Configuration\GeneratorConfigCollection;
use Fnematov\ScrambleLaravelData\Configuration\InferConfig;
use Fnematov\ScrambleLaravelData\Configuration\OperationTransformers;
use Fnematov\ScrambleLaravelData\Console\Commands\AnalyzeDocumentation;
use Fnematov\ScrambleLaravelData\Console\Commands\CacheDocumentation;
use Fnematov\ScrambleLaravelData\Console\Commands\ClearDocumentationCache;
use Fnematov\ScrambleLaravelData\Console\Commands\DiffDocumentation;
use Fnematov\ScrambleLaravelData\Console\Commands\ExportDocumentation;
use Fnematov\ScrambleLaravelData\Contracts\RouteProvider as RouteProviderContract;
use Fnematov\ScrambleLaravelData\DocumentTransformers\AddDocumentTags;
use Fnematov\ScrambleLaravelData\DocumentTransformers\CleanupUnusedResponseReferencesTransformer;
use Fnematov\ScrambleLaravelData\Extensions\ExceptionToResponseExtension;
use Fnematov\ScrambleLaravelData\Extensions\OperationExtension;
use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Http\Middleware\RestrictedDocsAccess;
use Fnematov\ScrambleLaravelData\Infer\Definition\FunctionLikeDefinition;
use Fnematov\ScrambleLaravelData\Infer\Extensions\ExtensionsBroker;
use Fnematov\ScrambleLaravelData\Infer\Extensions\IndexBuildingBroker;
use Fnematov\ScrambleLaravelData\Infer\Extensions\InferExtension;
use Fnematov\ScrambleLaravelData\Infer\Scope\Index;
use Fnematov\ScrambleLaravelData\Infer\Scope\LazyShallowReflectionIndex;
use Fnematov\ScrambleLaravelData\Infer\Services\FileParser;
use Fnematov\ScrambleLaravelData\Support\DevTools;
use Fnematov\ScrambleLaravelData\Support\DocsAssets;
use Fnematov\ScrambleLaravelData\Support\ExceptionToResponseExtensions\AuthenticationExceptionToResponseExtension;
use Fnematov\ScrambleLaravelData\Support\ExceptionToResponseExtensions\AuthorizationExceptionToResponseExtension;
use Fnematov\ScrambleLaravelData\Support\ExceptionToResponseExtensions\ErrorEnvelopeExceptionToResponseExtension;
use Fnematov\ScrambleLaravelData\Support\ExceptionToResponseExtensions\HttpExceptionToResponseExtension;
use Fnematov\ScrambleLaravelData\Support\ExceptionToResponseExtensions\NotFoundExceptionToResponseExtension;
use Fnematov\ScrambleLaravelData\Support\ExceptionToResponseExtensions\ValidationExceptionToResponseExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\IndexBuilders\IndexBuilder;
use Fnematov\ScrambleLaravelData\Support\IndexBuilders\PaginatorsCandidatesBuilder;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AbortHelpersExceptionInfer;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterAnonymousResourceCollectionDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterCursorPaginatorDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterEloquentBuilderDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterEloquentCollectionDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterEloquentRelationDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterEnumRuleDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterInRuleDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterJsonApiResourceDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterJsonResourceDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterLengthAwarePaginatorDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterModelDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterPaginatorDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterResourceCollectionDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\AfterResponseDefinitionCreatedExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\ArrayMergeReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\ArrStaticMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\DateTimeMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\EloquentBuilderExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\FacadeStaticMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\JsonApiResourceCollectionMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\JsonApiResourceMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\JsonResourceExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\JsonResponseMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\LaravelDataPaginatedInferExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\ListEnvelopeInferExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\ModelExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\PaginateMethodsReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\PossibleExceptionInfer;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\RedirectorTypeInfer;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\RequestExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\ResourceCollectionTypeInfer;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\ResourceResponseMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\ResponseFactoryTypeInfer;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\RuleStaticMethodReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\ShallowFunctionDefinition;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\StorageResponseTypeInfer;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\TransformsToResourceCollectionExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\TranslationReturnTypeExtension;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\TypeTraceInfer;
use Fnematov\ScrambleLaravelData\Support\InferExtensions\ValidatorTypeInfer;
use Fnematov\ScrambleLaravelData\Support\ProNudge\Extensions\QueryBuilderUsageNudgeExtension;
use Fnematov\ScrambleLaravelData\Support\Relations\RelationsDocumentTransformer;
use Fnematov\ScrambleLaravelData\Support\RouteProviders\RouteProvider;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Fnematov\ScrambleLaravelData\Support\Type\VoidType;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\ArrayableToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\BinaryFileResponseToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\CarbonInterfaceToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\CollectionToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\CursorPaginatorTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\EloquentCollectionToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\EnumToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\JsonApiAnonymousCollectionTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\JsonApiPaginatedResourceResponseToSchemaExtension;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\JsonApiResourceResponseToSchemaExtension;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\JsonApiResourceTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\JsonResourceTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\LaravelDataCollectionTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\LaravelDataListTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\LaravelDataPaginatedTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\LaravelDataTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\LengthAwarePaginatorTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\ListEnvelopeTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\PaginatedResourceResponseTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\PaginatorTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\PlainObjectToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\RedirectResponseToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\ResourceCollectionTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\ResourceResponseTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\ResponsableTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\ResponseTypeToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\StreamedResponseToSchema;
use Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions\VoidTypeToSchema;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Routing\Router;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class ScrambleServiceProvider extends PackageServiceProvider
{
    /** @var array<class-string, class-string> */
    public $bindings = [
        RouteProviderContract::class => RouteProvider::class,
    ];

    public $singletons = [
        PrettyPrinter::class => PrettyPrinter\Standard::class,
        GeneratorConfigCollection::class => GeneratorConfigCollection::class,
        InferConfig::class => InferConfig::class,
        CacheableGenerator::class => CacheableGenerator::class,
    ];

    public function configurePackage(Package $package): void
    {
        $package
            ->name('scramble')
            ->hasConfigFile()
            ->hasCommand(ExportDocumentation::class)
            ->hasCommand(AnalyzeDocumentation::class)
            ->hasCommand(CacheDocumentation::class)
            ->hasCommand(ClearDocumentationCache::class)
            ->hasCommand(DiffDocumentation::class)
            ->hasViews('scramble');

        $this->app->singleton(FileParser::class, function () {
            return new FileParser(
                (new ParserFactory)->createForHostVersion()
            );
        });

        $this->app->singleton(LazyShallowReflectionIndex::class, function () {
            return new LazyShallowReflectionIndex(
                // Abort helpers are handled in the extension and these definitions are needed to avoid leaking the
                // annotated exceptions to the caller's definitions.
                functions: [
                    'abort' => $abortType = new FunctionLikeDefinition(type: new FunctionType('abort', returnType: new VoidType)),
                    'abort_if' => $abortType,
                    'abort_unless' => $abortType,
                    'throw_if' => $throwType = new FunctionLikeDefinition(type: new FunctionType('throw_if', returnType: new VoidType)),
                    'throw_unless' => $throwType,
                ]
            );
        });

        $this->app->scoped(Index::class, function () {
            $index = new Index;
            foreach ((require __DIR__.'/../dictionaries/classMap.php') ?: [] as $className => $serializedClassDefinition) {
                $index->classesDefinitions[$className] = unserialize($serializedClassDefinition);
            }

            $templates = [$tValue = new TemplateType('TValue')];
            $index->functionsDefinitions['tap'] = new ShallowFunctionDefinition(
                type: tap(new FunctionType(
                    name: 'tap',
                    arguments: [
                        'value' => $tValue,
                    ],
                    returnType: $tValue,
                ), function (FunctionType $type) use ($templates) {
                    $type->templates = $templates;
                })
            );

            return $index;
        });

        $this->app->scoped(Infer::class);

        $this->app->when(ExtensionsBroker::class)
            ->needs('$extensions')
            ->give(function ($app) {
                $extensions = array_merge(config('scramble.extensions', []), Scramble::$extensions);

                $inferExtensionsClasses = array_values(array_filter(
                    $extensions,
                    fn ($e) => is_a($e, InferExtension::class, true),
                ));

                $inferExtensionsClasses = array_merge($inferExtensionsClasses, [
                    JsonApiResourceMethodReturnTypeExtension::class,
                    JsonApiResourceCollectionMethodReturnTypeExtension::class,
                    AfterJsonApiResourceDefinitionCreatedExtension::class,
                    AfterEloquentBuilderDefinitionCreatedExtension::class,
                    AfterEloquentRelationDefinitionCreatedExtension::class,
                    AfterModelDefinitionCreatedExtension::class,
                    AfterEloquentCollectionDefinitionCreatedExtension::class,
                    JsonResourceExtension::class,
                    ResourceResponseMethodReturnTypeExtension::class,
                    JsonResponseMethodReturnTypeExtension::class,
                    ModelExtension::class,
                    TransformsToResourceCollectionExtension::class,
                    EloquentBuilderExtension::class,
                    RequestExtension::class,
                    AfterJsonResourceDefinitionCreatedExtension::class,
                    AfterLengthAwarePaginatorDefinitionCreatedExtension::class,
                    AfterPaginatorDefinitionCreatedExtension::class,
                    AfterCursorPaginatorDefinitionCreatedExtension::class,
                    AfterResourceCollectionDefinitionCreatedExtension::class,
                    AfterAnonymousResourceCollectionDefinitionCreatedExtension::class,
                    AfterResponseDefinitionCreatedExtension::class,
                    AfterEnumRuleDefinitionCreatedExtension::class,
                    AfterInRuleDefinitionCreatedExtension::class,
                    LaravelDataPaginatedInferExtension::class,
                    ListEnvelopeInferExtension::class,
                ]);

                return array_merge(
                    [
                        new PossibleExceptionInfer,
                        new AbortHelpersExceptionInfer,

                        new PaginateMethodsReturnTypeExtension,
                        new FacadeStaticMethodReturnTypeExtension,
                        new ArrStaticMethodReturnTypeExtension,
                        new RuleStaticMethodReturnTypeExtension,

                        new ValidatorTypeInfer,
                        new ResourceCollectionTypeInfer,
                        new ResponseFactoryTypeInfer,
                        new RedirectorTypeInfer,
                        new StorageResponseTypeInfer,

                        new ArrayMergeReturnTypeExtension,
                        new TranslationReturnTypeExtension,
                        new DateTimeMethodReturnTypeExtension,

                        /* Keep this extension last, so the trace info is preserved. */
                        new TypeTraceInfer,
                    ],
                    array_map(function ($class) {
                        return app($class);
                    }, $inferExtensionsClasses)
                );
            });

        $this->app->when(IndexBuildingBroker::class)
            ->needs('$indexBuilders')
            ->give(function () {
                $extensions = array_merge(config('scramble.extensions', []), Scramble::$extensions);

                $indexBuilders = array_values(array_filter(
                    $extensions,
                    fn ($e) => is_a($e, IndexBuilder::class, true),
                ));

                return array_map(function ($class) {
                    return app($class);
                }, array_merge([PaginatorsCandidatesBuilder::class], $indexBuilders));
            });

        $this->app->bind(TypeTransformer::class, function (Application $application, array $parameters) {
            $extensions = array_merge(config('scramble.extensions', []), Scramble::$extensions);

            $typesToSchemaExtensions = array_values(array_filter(
                $extensions,
                fn ($e) => is_a($e, TypeToSchemaExtension::class, true),
            ));

            $exceptionToResponseExtensions = array_values(array_filter(
                $extensions,
                fn ($e) => is_a($e, ExceptionToResponseExtension::class, true),
            ));

            return new TypeTransformer(
                $parameters['infer'] ?? $application->make(Infer::class),
                $parameters['context'],
                typeToSchemaExtensionsClasses: $parameters['typeToSchemaExtensions'] ?? array_merge([
                    PlainObjectToSchema::class,
                    ResponsableTypeToSchema::class,
                    ArrayableToSchema::class,
                    EnumToSchema::class,
                    JsonResourceTypeToSchema::class,
                    JsonApiResourceTypeToSchema::class,
                    CollectionToSchema::class,
                    EloquentCollectionToSchema::class,
                    ResourceCollectionTypeToSchema::class,
                    CursorPaginatorTypeToSchema::class,
                    PaginatorTypeToSchema::class,
                    LengthAwarePaginatorTypeToSchema::class,
                    ResponseTypeToSchema::class,
                    BinaryFileResponseToSchema::class,
                    StreamedResponseToSchema::class,
                    RedirectResponseToSchema::class,
                    ResourceResponseTypeToSchema::class,
                    PaginatedResourceResponseTypeToSchema::class,
                    JsonApiAnonymousCollectionTypeToSchema::class,
                    JsonApiResourceResponseToSchemaExtension::class,
                    JsonApiPaginatedResourceResponseToSchemaExtension::class,
                    CarbonInterfaceToSchema::class,
                    LaravelDataTypeToSchema::class,
                    LaravelDataCollectionTypeToSchema::class,
                    LaravelDataListTypeToSchema::class,
                    LaravelDataPaginatedTypeToSchema::class,
                    ListEnvelopeTypeToSchema::class,
                    VoidTypeToSchema::class,
                ], $typesToSchemaExtensions),
                exceptionToResponseExtensionsClasses: $parameters['exceptionToResponseExtensions'] ?? array_merge([
                    ValidationExceptionToResponseExtension::class,
                    AuthorizationExceptionToResponseExtension::class,
                    AuthenticationExceptionToResponseExtension::class,
                    HttpExceptionToResponseExtension::class,
                    NotFoundExceptionToResponseExtension::class,
                    ErrorEnvelopeExceptionToResponseExtension::class,
                ], $exceptionToResponseExtensions),
            );
        });
    }

    public function bootingPackage()
    {
        $this->publishes([
            DocsAssets::fabricDistPath() => public_path(DocsAssets::FABRIC_PUBLIC_DIRECTORY),
        ], 'scramble-fabric-assets');

        Scramble::configure()
            ->useConfig(config('scramble'))
            ->withOperationTransformers(function (OperationTransformers $transformers) {
                $extensions = array_merge(config('scramble.extensions', []), Scramble::$extensions);

                $operationExtensions = array_values(array_filter(
                    $extensions,
                    fn ($e) => is_a($e, OperationExtension::class, true),
                ));

                $transformers->append($operationExtensions);
            })
            ->withDocumentTransformers([
                AddDocumentTags::class,
                RelationsDocumentTransformer::class,
                CleanupUnusedResponseReferencesTransformer::class,
            ]);

        Scramble::infer()
            ->configure()
            ->buildDefinitionsUsingAstFor([
                Attribute::class,
            ]);

        if (Scramble::$defaultRoutesIgnored) {
            Scramble::configure()->expose(false);
        }

        $this->registerProNudge();

        $this->app->booted(function () {
            $this->registerRoutes();
        });
    }

    private function registerProNudge(): void
    {
        if (class_exists('Dedoc\ScramblePro\ScrambleProServiceProvider')) {
            return;
        }

        // Laravel Data is documented by this package itself, so only Query Builder usage is nudged.
        Scramble::configure()
            ->withOperationTransformers([
                QueryBuilderUsageNudgeExtension::class,
            ]);
    }

    private function registerRoutes(): void
    {
        $this->registerDevToolsAssetsRoute();

        foreach (Scramble::getConfigurationsInstance()->all() as $api => $generatorConfig) {
            /** @var Router $router */
            $router = $this->app->get(Router::class);

            if ($generatorConfig->uiRoute) {
                $cb = is_callable($generatorConfig->uiRoute)
                    ? $generatorConfig->uiRoute
                    : fn ($router, $action) => $router->get($generatorConfig->uiRoute, $action);

                $cb($router, function (CacheableGenerator $generator) use ($api) {
                    $config = Scramble::getGeneratorConfig($api);
                    $result = $generator->generate($config);

                    return view($config->renderer()->view, [
                        /*
                         * `spec` here is for backward compatibility in case there is a
                         * stale published view that expects it to exist, will be removed in 1.0
                         */
                        'spec' => $result->spec($config->openApiVersion()),
                        'config' => $config,
                        'result' => $result,
                    ]);
                })->middleware($generatorConfig->get('middleware', [RestrictedDocsAccess::class]));
            }

            if ($generatorConfig->documentRoute) {
                $cb = is_callable($generatorConfig->documentRoute)
                    ? $generatorConfig->documentRoute
                    : fn ($router, $action) => $router->get($generatorConfig->documentRoute, $action);

                $cb($router, function (CacheableGenerator $generator) use ($api) {
                    $config = Scramble::getGeneratorConfig($api);

                    return response()->json($generator($config), options: JSON_PRETTY_PRINT);
                })->middleware($generatorConfig->get('middleware', [RestrictedDocsAccess::class]));
            }
        }
    }

    private function registerDevToolsAssetsRoute(): void
    {
        if (! DevTools::enabled()) {
            return;
        }

        /** @var Router $router */
        $router = $this->app->get(Router::class);
        $middleware = array_values(array_filter(
            (array) config('scramble.middleware', [RestrictedDocsAccess::class]),
            fn ($middleware) => is_string($middleware),
        ));

        $router->get('_scramble/dev-tools/devtools.js', function () {
            $path = DevTools::assetPath();

            abort_unless(is_file($path), 404);

            return response()->file($path, [
                'Cache-Control' => 'no-store',
                'Content-Type' => 'text/javascript; charset=UTF-8',
            ]);
        })
            ->name('scramble.dev-tools.asset')
            ->middleware($middleware);
    }
}
