<?php

namespace Fnematov\ScrambleLaravelData\Support\RuleTransforming;

use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\ContainerUtils;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;
use Illuminate\Support\Collection;

class RuleTransformerContext
{
    /**
     * @param  Collection<int, Rule>  $fieldRules
     */
    public function __construct(
        public string $field,
        public Collection $fieldRules,
        public OpenApi $openApi,
        public GeneratorConfig $config,
    ) {}

    /**
     * @param  array{field?: string, fieldRules?: Collection<int, Rule>}  $bindings
     */
    public static function makeFromOpenApiContext(OpenApiContext $openApiContext, array $bindings = []): self
    {
        return ContainerUtils::makeContextable(RuleTransformerContext::class, [
            OpenApi::class => $openApiContext->openApi,
            GeneratorConfig::class => $openApiContext->config,
            ...$bindings,
        ]);
    }
}
