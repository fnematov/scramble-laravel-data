<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use BackedEnum;
use DateTimeInterface;
use Fnematov\ScrambleLaravelData\Attributes\SchemaName;
use Fnematov\ScrambleLaravelData\Diagnostics\DiagnosticSeverity;
use Fnematov\ScrambleLaravelData\Diagnostics\GenericDiagnostic;
use Fnematov\ScrambleLaravelData\DocumentTransformers\ApplyExampleProviders;
use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\Generator\ClassBasedReference;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\AnyOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Combined\OneOf;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\Discriminator;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ArrayType as OpenApiArrayType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\BooleanType as OpenApiBooleanType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\IntegerType as OpenApiIntegerType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\MixedType as OpenApiMixedType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\NullType as OpenApiNullType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\NumberType as OpenApiNumberType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType as OpenApiObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType as OpenApiStringType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type as OpenApiType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\UnknownType as OpenApiUnknownType;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\LaravelData\LazyDefaults;
use Fnematov\ScrambleLaravelData\Support\LaravelData\MorphMap;
use Fnematov\ScrambleLaravelData\Support\LaravelData\PropertyDocs;
use Fnematov\ScrambleLaravelData\Support\LaravelData\SchemaExample;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\PhpRegex;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\RuleSetToSchemaTransformer;
use Fnematov\ScrambleLaravelData\Support\RuleTransforming\RuleTransformerContext;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use LogicException;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprIntegerNode;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayTypeNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\NullableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;
use Spatie\LaravelData\Attributes\FromRouteParameter;
use Spatie\LaravelData\Attributes\Validation\StringValidationAttribute;
use Spatie\LaravelData\Attributes\Validation\ValidationAttribute;
use Spatie\LaravelData\Attributes\WithCast;
use Spatie\LaravelData\Attributes\WithTransformer;
use Spatie\LaravelData\Casts\DateTimeInterfaceCast;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\Enums\DataTypeKind;
use Spatie\LaravelData\Lazy;
use Spatie\LaravelData\Optional;
use Spatie\LaravelData\Support\DataConfig;
use Spatie\LaravelData\Support\DataProperty;
use Spatie\LaravelData\Transformers\DateTimeInterfaceTransformer;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class LaravelDataTypeToSchema extends TypeToSchemaExtension
{
    private const TYPE_RULES = ['string', 'int', 'integer', 'numeric', 'decimal', 'bool', 'boolean', 'array'];

    /** @var array<string, bool> Track classes currently being built to prevent infinite recursion */
    private static array $buildingClasses = [];

    protected OpenApiContext $openApiContext;

    public function __construct(
        Infer $infer,
        TypeTransformer $openApiTransformer,
        Components $components,
        OpenApiContext $openApiContext,
    ) {
        parent::__construct($infer, $openApiTransformer, $components);
        $this->openApiContext = $openApiContext;
    }

    public function shouldHandle(Type $type): bool
    {
        return $type instanceof ObjectType
            && $type->isInstanceOf(Data::class);
    }

    public function toSchema(Type $type): OpenApiType
    {
        /** @var ObjectType $type */
        return self::morphSchema($type->name, $this->openApiTransformer, $this->components)
            ?? self::buildSchemaFromDataClass($type->name, $this->openApiTransformer, $this->components);
    }

    public function toResponse(Type $type): Response
    {
        /** @var ObjectType $type */
        $schema = $this->openApiTransformer->transform($type);

        if ($wrapKey = self::wrapKey($type->name)) {
            $schema = (new OpenApiObjectType)
                ->addProperty($wrapKey, $schema)
                ->setRequired([$wrapKey]);
        }

        $response = Response::make(200)
            ->setDescription('`'.$this->openApiContext->references->schemas->uniqueName($type->name).'`')
            ->setContent('application/json', Schema::fromType($schema));

        $response->setAttribute('laravelDataClass', $type->name);
        $response->setAttribute('laravelDataPartials', $type->name);

        return $response;
    }

    /**
     * The key laravel-data wraps a top-level response in: the class's defaultWrap(), else config('data.wrap').
     */
    public static function wrapKey(string $className): ?string
    {
        if (class_exists($className) && method_exists($className, 'defaultWrap')) {
            try {
                $instance = (new ReflectionClass($className))->newInstanceWithoutConstructor();
                $key = method_exists($instance, 'defaultWrap') ? $instance->defaultWrap() : null;
            } catch (\Throwable) {
                return null;
            }

            return is_string($key) && $key !== '' ? $key : null;
        }

        return self::globalWrapKey();
    }

    public static function globalWrapKey(): ?string
    {
        $key = config('data.wrap');

        return is_string($key) && $key !== '' ? $key : null;
    }

    /**
     * laravel-data answers a POST with 201 unless the class overrides calculateResponseStatus(), whose result is not known statically.
     */
    public static function responseStatus(string $className, string $method): int
    {
        $declaringClass = (new ReflectionMethod($className, 'calculateResponseStatus'))->getDeclaringClass()->getName();

        $usesDefault = str_starts_with($declaringClass, 'Spatie\\LaravelData\\');

        return $usesDefault && strtolower($method) === 'post' ? 201 : 200;
    }

    public function reference(ObjectType $type): Reference
    {
        return ClassBasedReference::create('schemas', $type->name, $this->components);
    }

    /**
     * Build OpenAPI schema from a Data class using reflection.
     */
    public static function buildSchemaFromDataClass(
        string $className,
        ?TypeTransformer $transformer = null,
        ?Components $components = null,
        bool $input = false,
    ): OpenApiObjectType {
        // Prevent infinite recursion for self-referencing Data classes
        if (isset(self::$buildingClasses[$className]) || ! class_exists($className)) {
            return new OpenApiObjectType;
        }

        if ($input && PropertyDocs::rebuildsInput($className)) {
            $transformer?->context->diagnostics->report(new GenericDiagnostic(
                DiagnosticSeverity::Warning,
                "{$className} rebuilds its input in prepareForPipeline(), so its request fields are not its properties and are left undocumented; document the request body explicitly.",
            ));

            return new OpenApiObjectType;
        }

        self::$buildingClasses[$className] = true;

        try {
            $schema = new OpenApiObjectType;
            $schema->setAttribute(ApplyExampleProviders::DATA_CLASS, $className);
            $required = [];
            $rules = $input && $transformer ? self::validationRules($className, $transformer) : null;
            $excluded = $input ? [] : self::permanentPartials($className, 'excludeProperties');
            $defaultIncludes = $input ? [] : array_diff([...self::defaultIncludes($className), ...LazyDefaults::alwaysIncluded($className)], $excluded);
            $only = $input ? [] : self::permanentPartials($className, 'onlyProperties');
            $except = $input ? [] : self::permanentPartials($className, 'exceptProperties');
            $hiddenLazy = ! $input && config('scramble.laravel_data.default_lazy', 'optional') === 'hidden'
                ? array_values(array_diff(LazyDefaults::defaultLazy($className), $defaultIncludes))
                : [];

            foreach (app(DataConfig::class)->getDataClass($className)->properties as $dataProperty) {
                // laravel-data never reads a computed property from the request, nor sends a hidden one.
                if ($input ? $dataProperty->computed : $dataProperty->hidden) {
                    continue;
                }

                $names = [$dataProperty->name, self::mappedName($dataProperty, false)];

                if (array_intersect($names, $except) || ($only !== [] && ! in_array('*', $only, true) && ! array_intersect($names, $only))) {
                    continue;
                }

                // A default lazy no factory includes and no request may include is never sent.
                if (in_array($dataProperty->name, $hiddenLazy, true) && ! self::requestIncludable($className, $dataProperty->name)) {
                    continue;
                }

                $property = new ReflectionProperty($className, $dataProperty->name);
                $fromRoute = $input ? self::routeParameterSource($property) : null;

                // A value laravel-data always takes from the route is no request field.
                if ($fromRoute?->shouldBeReplacedWhenPresentInPayload()) {
                    continue;
                }

                $propertyName = self::mappedName($dataProperty, $input);
                $propertyType = $property->getType();

                $openApiType = self::resolveDocType($property, $transformer, $components, $input)
                    ?? self::resolveIterableType($dataProperty, $property, $transformer, $components, $input)
                    ?? self::resolvePropertyType($propertyType, $property, $transformer, $components, $input);
                self::assertTyped($className, $property, $openApiType, $input);
                $openApiType = self::applyValidationAttributes($property, $openApiType, $input ? null : $transformer);
                $openApiType = self::applyDefaultValue($dataProperty, $openApiType);
                $openApiType = self::applyDocs($property, $openApiType);

                $isRequired = $input
                    ? $propertyType
                        && ! $propertyType->allowsNull()
                        && ! $dataProperty->hasDefaultValue
                        && ! $dataProperty->type->isOptional
                        && $dataProperty->type->lazyType === null
                    : ! $dataProperty->type->isOptional
                        && ($dataProperty->type->lazyType === null || in_array($dataProperty->name, $defaultIncludes, true));

                if (! $input && $dataProperty->computed && ! $openApiType instanceof Reference) {
                    $openApiType->readOnly();
                }

                if ($transformer && $rules !== null && array_key_exists($propertyName, $rules)) {
                    [$openApiType, $isRequired] = self::applyRules($rules[$propertyName], $openApiType, $transformer, self::propertyLabel($property));
                }

                $schema->addProperty($propertyName, $openApiType);

                if ($isRequired && ! $fromRoute) {
                    $required[] = $propertyName;
                }
            }

            if ($required) {
                $schema->setRequired($required);
            }

            if ($summary = PropertyDocs::classSummary($className)) {
                $schema->setDescription($summary);
            }

            if (! $input && config('scramble.laravel_data.examples', true)) {
                $schema->setAttribute(ApplyExampleProviders::AUTO_EXAMPLE, true);

                if (($example = SchemaExample::forComponent($schema)) !== null) {
                    $schema->examples([$example]);
                }
            }

            return $schema;
        } finally {
            unset(self::$buildingClasses[$className]);
        }
    }

    private static function routeParameterSource(ReflectionProperty $property): ?FromRouteParameter
    {
        $attribute = $property->getAttributes(FromRouteParameter::class, \ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;

        return $attribute?->newInstance();
    }

    /**
     * The lazy properties a Data always sends: the plain names `includeProperties()` returns.
     *
     * @return list<string>
     */
    private static function defaultIncludes(string $className): array
    {
        return array_values(array_unique(array_map(
            fn (string $name) => Str::before($name, '.'),
            self::permanentPartials($className, 'includeProperties', nested: true),
        )));
    }

    private static function requestIncludable(string $className, string $property): bool
    {
        try {
            $allowed = method_exists($className, 'allowedRequestIncludes') ? $className::allowedRequestIncludes() : [];
        } catch (\Throwable) {
            return true;
        }

        if ($allowed === null) {
            return true;
        }

        foreach (is_array($allowed) ? $allowed : [] as $name) {
            if (is_string($name) && ($name === '*' || Str::before($name, '.') === $property)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A permanent partial method's plain names, read off an uninitialised instance; a conditional entry (a
     * closure) or a method that reads state is left out. Without `$nested`, a dotted path (which targets a
     * nested Data) is left out too.
     *
     * @param  'includeProperties'|'excludeProperties'|'onlyProperties'|'exceptProperties'  $method
     * @return list<string>
     */
    private static function permanentPartials(string $className, string $method, bool $nested = false): array
    {
        if (! class_exists($className) || ! method_exists($className, $method)) {
            return [];
        }

        try {
            $instance = (new ReflectionClass($className))->newInstanceWithoutConstructor();
            $entries = (new \ReflectionMethod($instance, $method))->invoke($instance);
        } catch (\Throwable) {
            return [];
        }

        $names = [];

        foreach (is_array($entries) ? $entries : [] as $key => $value) {
            $name = match (true) {
                is_int($key) && is_string($value) => $value,
                is_string($key) && $value === true => $key,
                default => null,
            };

            if ($name !== null && ($nested || ! str_contains($name, '.'))) {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * The rules laravel-data validates a request with: attributes, inferred rules and rules(), keyed by input name.
     *
     * @return array<string, array<int, ValidationRule|string>|string>|null null when rules() cannot run without a real request
     */
    private static function validationRules(string $className, TypeTransformer $transformer): ?array
    {
        try {
            return $className::getValidationRules([]);
        } catch (\Throwable $exception) {
            $transformer->context->diagnostics->report(new GenericDiagnostic(
                DiagnosticSeverity::Warning,
                "{$className}: the validation rules could not be resolved without a request ({$exception->getMessage()}); the request schema follows the property types only.",
            ));

            return null;
        }
    }

    /**
     * The type rules are dropped once the property's own type is known: `array` would erase the item type.
     *
     * @param  array<int, ValidationRule|string>|string  $rules
     * @return array{OpenApiType, bool}
     */
    private static function applyRules(array|string $rules, OpenApiType $type, TypeTransformer $transformer, string $field): array
    {
        // laravel-data's own object rules (EnsurePropertyMorphable) recurse forever when cast to a string.
        $rules = RuleSetToSchemaTransformer::normalizeAndPrioritizeRules(array_values(array_filter(
            is_string($rules) ? explode('|', $rules) : $rules,
            fn ($rule) => ! $rule instanceof ValidationAttribute || $rule instanceof StringValidationAttribute,
        )));

        $isRequired = ! $rules->containsStrict('sometimes')
            && ($rules->containsStrict('required') || $rules->containsStrict('present'));

        if ($type instanceof Reference) {
            return [$type, $isRequired];
        }

        if (! $type instanceof OpenApiUnknownType) {
            $rules = $rules->reject(fn ($rule) => is_string($rule) && in_array($rule, self::TYPE_RULES, true));
        }

        $rules = $rules->values();

        $transformed = (new RuleSetToSchemaTransformer($transformer, $transformer->context->config->ruleTransformers))
            ->transform($rules->all(), $type, RuleTransformerContext::makeFromOpenApiContext($transformer->context, [
                'field' => $field,
                'fieldRules' => $rules,
            ]));

        return [$transformed, $isRequired];
    }

    private static function applyDocs(ReflectionProperty $property, OpenApiType $openApiType): OpenApiType
    {
        if ($openApiType instanceof Reference) {
            return $openApiType;
        }

        $docs = PropertyDocs::meta($property);

        if ($docs['description'] !== '' && $openApiType->description === '') {
            $openApiType->setDescription($docs['description']);
        }

        if ($docs['examples']) {
            $openApiType->examples($docs['examples']);
        }

        if ($docs['deprecated']) {
            $openApiType->deprecated(true);
        }

        return $openApiType;
    }

    /**
     * laravel-data reads a promoted property's default from the constructor parameter, which reflection on the property misses.
     */
    private static function applyDefaultValue(DataProperty $dataProperty, OpenApiType $openApiType): OpenApiType
    {
        if (! $dataProperty->hasDefaultValue || $openApiType instanceof Reference) {
            return $openApiType;
        }

        $default = $dataProperty->defaultValue instanceof BackedEnum
            ? $dataProperty->defaultValue->value
            : $dataProperty->defaultValue;

        if (is_scalar($default) || is_array($default)) {
            $openApiType->default($default);
        }

        return $openApiType;
    }

    /**
     * A reference to the Data class component, registering the component on first use.
     *
     * A request reads its own names and rules, so it gets its own component next to the response one.
     */
    public static function dataReference(string $className, TypeTransformer $transformer, Components $components, bool $input = false): OpenApiType
    {
        if (! $input) {
            return $transformer->transform(new ObjectType($className));
        }

        $key = self::inputSchemaKey($className);

        if (! $components->hasSchema($key)) {
            // Placeholder first, so a self-referencing class resolves to its own reference.
            $components->addSchema($key, Schema::fromType(new OpenApiUnknownType));
            $components->addSchema($key, Schema::fromType(
                self::morphSchema($className, $transformer, $components, $input)
                    ?? self::buildSchemaFromDataClass($className, $transformer, $components, $input),
            ));
        }

        return new Reference('schemas', $key, $components);
    }

    /**
     * An abstract property-morphable Data: one of the classes `morph()` resolves, told apart by its morph property.
     */
    private static function morphSchema(string $className, TypeTransformer $transformer, Components $components, bool $input = false): ?OpenApiType
    {
        if (! $morphMap = MorphMap::of($className)) {
            return null;
        }

        $discriminator = new Discriminator(self::mappedName($morphMap->property, $input));
        $items = [];

        foreach ($morphMap->classes as $value => $concreteClass) {
            $reference = self::dataReference($concreteClass, $transformer, $components, $input);

            if (! $reference instanceof Reference) {
                return null;
            }

            $items[$reference->getUri()] = $reference;
            $discriminator->addMapping((string) $value, $reference->getUri());
        }

        return (new OneOf)->setItems(array_values($items))->setDiscriminator($discriminator);
    }

    /**
     * A collection property typed by laravel-data's own reading of it: `#[DataCollectionOf]`, `list<T>`, `Collection<int, T>`, `T[]`.
     */
    private static function resolveIterableType(
        DataProperty $dataProperty,
        ReflectionProperty $property,
        ?TypeTransformer $transformer,
        ?Components $components,
        bool $input,
    ): ?OpenApiType {
        $type = $dataProperty->type;

        $items = match (true) {
            $type->kind->isDataCollectable() && $type->dataClass !== null => self::resolveDataClass($type->dataClass, $transformer, $components, $input),
            $type->kind->isNonDataIteratable() && $type->iterableItemType !== null => self::resolveItemType($type->iterableItemType, $property, $transformer, $components, $input),
            default => null,
        };

        if (! $items) {
            return null;
        }

        if (PropertyDocs::isTextKeyed($dataProperty, $property)) {
            return self::textKeyedMap($property, $items, $type->isNullable);
        }

        $array = (new OpenApiArrayType)->setItems($items);

        $cursor = in_array($type->kind, [DataTypeKind::DataCursorPaginatedCollection, DataTypeKind::DataCursorPaginator], true);
        $paginated = $cursor || in_array($type->kind, [DataTypeKind::DataPaginatedCollection, DataTypeKind::DataPaginator], true);

        $schema = $paginated && ! $input
            ? LaravelDataCollectionTypeToSchema::paginatedEnvelope($array, self::globalWrapKey() ?? 'data', $cursor)
            : $array;

        if ($type->isNullable) {
            $schema->nullable(true);
        }

        return $schema;
    }

    /**
     * A map keyed by text is a JSON object, except that PHP serialises an empty one as `[]`; set
     * `scramble.laravel_data.text_keyed_maps` to `fail` to refuse such properties instead of documenting them.
     */
    private static function textKeyedMap(ReflectionProperty $property, OpenApiType $values, bool $nullable): OpenApiType
    {
        if (config('scramble.laravel_data.text_keyed_maps', 'object') === 'fail') {
            throw new LogicException(self::propertyLabel($property).': a map keyed by text cannot be exported truthfully — an empty one serialises as [] — so model it as a list of Data that carries its key.');
        }

        $map = (new OpenApiObjectType)->additionalProperties($values);

        return $nullable ? $map->nullable(true) : $map;
    }

    /**
     * An array or collection property typed by its `@var` or the constructor's `@param`, read as phpdoc AST with
     * class names resolved against the file's imports: shapes, `list<…>`, `array<K, V>`, `T[]`, unions, nested.
     */
    private static function resolveDocType(
        ReflectionProperty $property,
        ?TypeTransformer $transformer,
        ?Components $components,
        bool $input,
    ): ?OpenApiType {
        if (! self::isArrayLike($property->getType())) {
            return null;
        }

        $node = PropertyDocs::type($property);
        $schema = $node ? self::docTypeToSchema($node, $property, $transformer, $components, $input) : null;

        if ($schema && ($property->getType()?->allowsNull() ?? false)) {
            $schema->nullable(true);
        }

        return $schema;
    }

    private static function isArrayLike(?\ReflectionType $type): bool
    {
        $names = match (true) {
            $type instanceof ReflectionNamedType => [$type->getName()],
            $type instanceof ReflectionUnionType => array_map(
                fn (\ReflectionType $member) => $member instanceof ReflectionNamedType ? $member->getName() : '',
                $type->getTypes(),
            ),
            default => [],
        };

        $names = array_values(array_filter($names, fn (string $name) => ! self::isMarkerType($name)));

        return count($names) === 1
            && (in_array($names[0], ['array', 'iterable'], true) || is_a($names[0], Collection::class, true));
    }

    /**
     * The schema a phpdoc type describes, or null when a part of it cannot be typed.
     */
    private static function docTypeToSchema(
        TypeNode $node,
        ReflectionProperty $property,
        ?TypeTransformer $transformer,
        ?Components $components,
        bool $input,
    ): ?OpenApiType {
        if ($node instanceof NullableTypeNode) {
            return self::docTypeToSchema($node->type, $property, $transformer, $components, $input)?->nullable(true);
        }

        if ($node instanceof UnionTypeNode) {
            return self::docUnionToSchema($node, $property, $transformer, $components, $input);
        }

        if ($node instanceof ArrayShapeNode) {
            return self::shapeObject($node, $property, $transformer, $components, $input);
        }

        if ($node instanceof ArrayTypeNode) {
            $items = self::docTypeToSchema($node->type, $property, $transformer, $components, $input);

            return $items ? (new OpenApiArrayType)->setItems($items) : null;
        }

        if ($node instanceof GenericTypeNode && $node->type instanceof IdentifierTypeNode && self::isListName($node->type->name)) {
            $generics = $node->genericTypes;
            $items = self::docTypeToSchema($generics[count($generics) - 1], $property, $transformer, $components, $input);
            $key = count($generics) > 1 ? $generics[0] : null;

            return match (true) {
                $items === null => null,
                $key instanceof IdentifierTypeNode && $key->name === 'string' => self::textKeyedMap($property, $items, false),
                default => (new OpenApiArrayType)->setItems($items),
            };
        }

        if ($node instanceof IdentifierTypeNode) {
            return $node->name === 'mixed'
                ? new OpenApiMixedType
                : self::resolveItemType($node->name, $property, $transformer, $components, $input);
        }

        return null;
    }

    private static function docUnionToSchema(
        UnionTypeNode $node,
        ReflectionProperty $property,
        ?TypeTransformer $transformer,
        ?Components $components,
        bool $input,
    ): ?OpenApiType {
        $isMarker = fn (TypeNode $member) => $member instanceof IdentifierTypeNode && self::isMarkerType(ltrim($member->name, '\\'));
        $members = array_values(array_filter($node->types, fn (TypeNode $member) => ! $isMarker($member)));
        $nullable = (bool) array_filter(
            $node->types,
            fn (TypeNode $member) => $member instanceof IdentifierTypeNode && $member->name === 'null',
        );

        if ($members === []) {
            return null;
        }

        $schemas = [];

        foreach ($members as $member) {
            if (! $schema = self::docTypeToSchema($member, $property, $transformer, $components, $input)) {
                return null;
            }

            $schemas[] = $schema;
        }

        if (count($schemas) === 1) {
            return $nullable ? $schemas[0]->nullable(true) : $schemas[0];
        }

        return (new AnyOf)->setItems($nullable ? [...$schemas, new OpenApiNullType] : $schemas);
    }

    private static function isListName(string $name): bool
    {
        return in_array($name, ['list', 'array', 'non-empty-list', 'non-empty-array', 'iterable'], true)
            || is_a($name, Collection::class, true)
            || is_a($name, DataCollection::class, true);
    }

    private static function shapeObject(
        ArrayShapeNode $shape,
        ReflectionProperty $property,
        ?TypeTransformer $transformer,
        ?Components $components,
        bool $input,
    ): OpenApiObjectType {
        $object = new OpenApiObjectType;
        $required = [];

        foreach ($shape->items as $item) {
            $key = match (true) {
                $item->keyName instanceof IdentifierTypeNode => $item->keyName->name,
                $item->keyName instanceof ConstExprStringNode => $item->keyName->value,
                $item->keyName instanceof ConstExprIntegerNode => $item->keyName->value,
                default => null,
            };

            if ($key === null) {
                continue;
            }

            $object->addProperty(
                (string) $key,
                self::docTypeToSchema($item->valueType, $property, $transformer, $components, $input) ?? new OpenApiUnknownType,
            );

            if (! $item->optional) {
                $required[] = $key;
            }
        }

        return $object->setRequired($required);
    }

    /**
     * With `scramble.laravel_data.unresolved_types` = `fail` a property the export cannot type fails it, instead of
     * shipping an untyped schema — a list whose element type is written nowhere included. A Data that rebuilds its
     * input in prepareForPipeline() is not checked for a request: its properties are not the request fields.
     */
    private static function assertTyped(string $className, ReflectionProperty $property, OpenApiType $type, bool $input): void
    {
        $untyped = $type instanceof OpenApiUnknownType
            || ($type instanceof OpenApiArrayType && $type->items->getAttribute('missing') === true);

        if (
            ! $untyped
            || config('scramble.laravel_data.unresolved_types', 'allow') !== 'fail'
            || ($input && PropertyDocs::rebuildsInput($className))
        ) {
            return;
        }

        throw new LogicException(self::propertyLabel($property).': the export cannot type this property; give it a Data, enum, class or scalar type, or a list whose element type #[DataCollectionOf] or @var names.');
    }

    private static function propertyLabel(ReflectionProperty $property): string
    {
        return $property->getDeclaringClass()->getName().'::$'.$property->getName();
    }

    private static function resolveItemType(
        string $typeName,
        ReflectionProperty $property,
        ?TypeTransformer $transformer,
        ?Components $components,
        bool $input,
    ): ?OpenApiType {
        if ($primitive = self::resolvePrimitiveType($typeName)) {
            return $primitive;
        }

        if (! class_exists($typeName) && ! interface_exists($typeName) && ! enum_exists($typeName)) {
            return null;
        }

        return self::resolveClassType($typeName, $property, $transformer, $components, $input);
    }

    private static function resolveDataClass(
        string $className,
        ?TypeTransformer $transformer,
        ?Components $components,
        bool $input,
    ): OpenApiType {
        if ($transformer && $components) {
            return self::dataReference($className, $transformer, $components, $input);
        }

        // Inline schemas cannot reference themselves.
        if (isset(self::$buildingClasses[$className])) {
            return new OpenApiObjectType;
        }

        return self::buildSchemaFromDataClass($className, $transformer, $components, $input);
    }

    /**
     * The request component key: `#[SchemaName(input: …)]`, or the response name with a `Request` suffix.
     */
    public static function inputSchemaKey(string $className): string
    {
        $schemaName = class_exists($className)
            ? ((new ReflectionClass($className))->getAttributes(SchemaName::class)[0] ?? null)?->newInstance()
            : null;

        if ($schemaName) {
            return $schemaName->input ?? $schemaName->name.'Request';
        }

        return $className.'Request';
    }

    /**
     * The key laravel-data reads (input) or writes (output) for the property.
     */
    public static function mappedName(DataProperty $property, bool $input): string
    {
        return ($input ? $property->inputMappedName : $property->outputMappedName) ?? $property->name;
    }

    private static function resolvePropertyType(
        ?\ReflectionType $type,
        ReflectionProperty $property,
        ?TypeTransformer $transformer,
        ?Components $components,
        bool $input = false,
    ): OpenApiType {
        if ($type === null) {
            return new OpenApiUnknownType;
        }

        if ($type instanceof ReflectionUnionType) {
            return self::resolveUnionType($type, $property, $transformer, $components, $input);
        }

        if (! $type instanceof ReflectionNamedType) {
            return new OpenApiUnknownType;
        }

        $openApiType = self::resolveNamedType($type, $property, $transformer, $components, $input);

        if ($type->allowsNull() && ! ($openApiType instanceof OpenApiUnknownType)) {
            $openApiType->nullable(true);
        }

        return $openApiType;
    }

    private static function resolveUnionType(
        ReflectionUnionType $type,
        ReflectionProperty $property,
        ?TypeTransformer $transformer,
        ?Components $components,
        bool $input = false,
    ): OpenApiType {
        $types = $type->getTypes();

        $isNullable = $type->allowsNull();

        $nonNullTypes = array_filter(
            $types,
            fn (\ReflectionType $t) => ! ($t instanceof ReflectionNamedType && self::isMarkerType($t->getName()))
        );

        $single = count($nonNullTypes) === 1 ? reset($nonNullTypes) : null;

        if ($single instanceof ReflectionNamedType) {
            $resolved = self::resolveNamedType($single, $property, $transformer, $components, $input);

            if ($isNullable) {
                $resolved->nullable(true);
            }

            return $resolved;
        }

        $members = [];

        foreach ($nonNullTypes as $member) {
            if (! $member instanceof ReflectionNamedType) {
                return new OpenApiUnknownType;
            }

            $members[] = self::resolveNamedType($member, $property, $transformer, $components, $input);
        }

        if ($isNullable) {
            $members[] = new OpenApiNullType;
        }

        return (new AnyOf)->setItems($members);
    }

    /**
     * Union members that carry no value type: `null`, and laravel-data's Optional and Lazy wrappers.
     */
    private static function isMarkerType(string $typeName): bool
    {
        return $typeName === 'null'
            || is_a($typeName, Optional::class, true)
            || is_a($typeName, Lazy::class, true);
    }

    private static function resolveNamedType(
        ReflectionNamedType $type,
        ReflectionProperty $property,
        ?TypeTransformer $transformer,
        ?Components $components,
        bool $input = false,
    ): OpenApiType {
        $typeName = $type->getName();

        return match ($typeName) {
            'string' => new OpenApiStringType,
            'int' => new OpenApiIntegerType,
            'float' => new OpenApiNumberType,
            'bool' => new OpenApiBooleanType,
            'true', 'false' => (new OpenApiBooleanType)->const($typeName === 'true'),
            'array' => self::resolveArrayType($property, $transformer, $components, $input),
            'mixed' => new OpenApiMixedType,
            default => self::resolveClassType($typeName, $property, $transformer, $components, $input),
        };
    }

    private static function resolveClassType(
        string $className,
        ReflectionProperty $property,
        ?TypeTransformer $transformer,
        ?Components $components,
        bool $input = false,
    ): OpenApiType {
        if (! class_exists($className) && ! interface_exists($className) && ! enum_exists($className)) {
            return new OpenApiUnknownType;
        }

        // File uploads
        if (is_a($className, UploadedFile::class, true)) {
            return (new OpenApiStringType)->format('binary')->contentMediaType('application/octet-stream');
        }

        // Nested Data classes
        if (is_subclass_of($className, Data::class)) {
            return self::resolveDataClass($className, $transformer, $components, $input);
        }

        if (is_a($className, DateTimeInterface::class, true)) {
            return (new OpenApiStringType)->format(self::isDateOnly(self::dateFormat($property, $input)) ? 'date' : 'date-time');
        }

        // Laravel/Spatie collections
        if (is_subclass_of($className, Collection::class) || is_a($className, DataCollection::class, true)) {
            return self::resolveArrayType($property, $transformer, $components, $input);
        }

        if (enum_exists($className) && ! is_subclass_of($className, BackedEnum::class)) {
            return self::unitEnum($className, $property, $transformer, $input);
        }

        // Every other class goes through the transformer, so enum components and user extensions apply.
        if ($transformer) {
            return $transformer->transform(new ObjectType($className));
        }

        if (is_subclass_of($className, BackedEnum::class)) {
            return self::inlineEnum($className);
        }

        return new OpenApiObjectType;
    }

    /**
     * laravel-data sends and reads only backed enums by itself; a unit enum has no value to serialise. With a
     * transformer (response) or cast (request) declared for it — on the property or in `data.transformers` /
     * `data.casts` — it is a string enum of its case names; otherwise it is documented as any value, with a
     * warning, or stops the export when `scramble.laravel_data.unresolved_types` is `fail`.
     *
     * @param  class-string<\UnitEnum>  $enumClass
     */
    private static function unitEnum(string $enumClass, ReflectionProperty $property, ?TypeTransformer $transformer, bool $input): OpenApiType
    {
        [$attributeClass, $configKey] = $input ? [WithCast::class, 'data.casts'] : [WithTransformer::class, 'data.transformers'];
        $globals = config($configKey, []);

        $handled = $property->getAttributes($attributeClass) !== []
            || collect(is_array($globals) ? array_keys($globals) : [])
                ->contains(fn ($key) => is_string($key) && is_a($enumClass, $key, true));

        if ($handled) {
            return (new OpenApiStringType)->enum(array_map(fn (\UnitEnum $case) => $case->name, $enumClass::cases()));
        }

        $message = $input
            ? self::propertyLabel($property).": laravel-data cannot read the unit enum {$enumClass} from a request without a cast; declare #[WithCast] or a data.casts entry for it."
            : self::propertyLabel($property).": laravel-data cannot send the unit enum {$enumClass} without a transformer (it has no value to serialise); declare #[WithTransformer] or a data.transformers entry for it.";

        if (config('scramble.laravel_data.unresolved_types', 'allow') === 'fail') {
            throw new LogicException($message);
        }

        $transformer?->context->diagnostics->report(new GenericDiagnostic(DiagnosticSeverity::Warning, $message));

        return new OpenApiMixedType;
    }

    /**
     * The format laravel-data writes a date with (output) or reads it with (input): the property's
     * `#[WithTransformer]` / `#[WithCast]` format, else `data.date_format`; the first of several.
     */
    private static function dateFormat(ReflectionProperty $property, bool $input): ?string
    {
        [$attributeClass, $handler] = $input
            ? [WithCast::class, DateTimeInterfaceCast::class]
            : [WithTransformer::class, DateTimeInterfaceTransformer::class];

        $format = null;

        foreach ($property->getAttributes($attributeClass) as $attribute) {
            $arguments = $attribute->getArguments();

            if (is_string($arguments[0] ?? null) && is_a($arguments[0], $handler, true)) {
                $format = $arguments['format'] ?? $arguments[1] ?? null;
            }
        }

        $format ??= config('data.date_format');
        $format = is_array($format) ? reset($format) : $format;

        return is_string($format) ? $format : null;
    }

    /**
     * A PHP date format with no time, zone or timestamp character, escaped characters ignored.
     */
    private static function isDateOnly(?string $format): bool
    {
        if ($format === null) {
            return false;
        }

        return ! preg_match('/[aABgGhHisuveIOPpTZcrU]/', (string) preg_replace('/\\\\./', '', $format));
    }

    /**
     * @param  class-string<BackedEnum>  $className
     */
    private static function inlineEnum(string $className): OpenApiType
    {
        $values = array_map(fn (BackedEnum $case) => $case->value, $className::cases());
        $backingType = (new \ReflectionEnum($className))->getBackingType()?->getName();

        return ($backingType === 'int' ? new OpenApiIntegerType : new OpenApiStringType)->enum($values);
    }

    private static function resolveArrayType(
        ReflectionProperty $property,
        ?TypeTransformer $transformer,
        ?Components $components,
        bool $input = false,
    ): OpenApiType {
        return self::resolveDocType($property, $transformer, $components, $input) ?? new OpenApiArrayType;
    }

    /**
     * Resolve a primitive type string to an OpenAPI type.
     */
    private static function resolvePrimitiveType(string $typeStr): ?OpenApiType
    {
        $typeStr = str_replace('|null', '', $typeStr);

        return match ($typeStr) {
            'string' => new OpenApiStringType,
            'int', 'integer' => new OpenApiIntegerType,
            'float', 'double', 'number' => new OpenApiNumberType,
            'bool', 'boolean' => new OpenApiBooleanType,
            default => null,
        };
    }

    /**
     * Apply Spatie Laravel Data validation attributes to the OpenAPI type.
     */
    private static function applyValidationAttributes(ReflectionProperty $property, OpenApiType $openApiType, ?TypeTransformer $diagnosticsFrom = null): OpenApiType
    {
        $attributes = $property->getAttributes(ValidationAttribute::class, \ReflectionAttribute::IS_INSTANCEOF);

        foreach ($attributes as $attribute) {
            try {
                $instance = $attribute->newInstance();
            } catch (\Throwable) {
                continue;
            }

            if (! $instance instanceof StringValidationAttribute) {
                continue;
            }

            $keyword = $instance::keyword();
            $params = $instance->parameters();

            $openApiType = $keyword === 'regex'
                ? self::applyRegexPattern($openApiType, $params, $property, $diagnosticsFrom)
                : self::applyValidationRule($openApiType, $keyword, $params);
        }

        return $openApiType;
    }

    /**
     * Apply a single validation rule keyword to the OpenAPI type.
     *
     * @param  array<int, mixed>  $params
     */
    private static function applyValidationRule(OpenApiType $type, string $keyword, array $params): OpenApiType
    {
        return match ($keyword) {
            'email' => $type instanceof OpenApiStringType ? $type->format('email') : $type,
            'url' => $type instanceof OpenApiStringType ? $type->format('uri') : $type,
            'uuid' => $type instanceof OpenApiStringType ? $type->format('uuid') : $type,
            'ulid' => $type instanceof OpenApiStringType ? $type->format('ulid') : $type,
            'ip' => $type instanceof OpenApiStringType ? self::eitherIpVersion($type) : $type,
            'ipv4' => $type instanceof OpenApiStringType ? $type->format('ipv4') : $type,
            'ipv6' => $type instanceof OpenApiStringType ? $type->format('ipv6') : $type,
            'date_format' => self::applyDateFormat($type, $params),
            'min' => self::applyMinConstraint($type, $params),
            'max' => self::applyMaxConstraint($type, $params),
            'size' => self::applySizeConstraint($type, $params),
            'between' => self::applyBetweenConstraint($type, $params),
            'nullable' => $type->nullable(true),
            default => $type,
        };
    }

    private static function eitherIpVersion(OpenApiStringType $type): OpenApiType
    {
        $versions = [(clone $type)->nullable(false)->format('ipv4'), (clone $type)->nullable(false)->format('ipv6')];

        return (new AnyOf)->setItems($type->nullable ? [...$versions, new OpenApiNullType] : $versions);
    }

    /**
     * @param  array<int, mixed>  $params
     */
    private static function applyDateFormat(OpenApiType $type, array $params): OpenApiType
    {
        if (! $type instanceof OpenApiStringType || empty($params)) {
            return $type;
        }

        $format = is_array($params[0]) ? ($params[0][0] ?? null) : $params[0];

        return match ($format) {
            'Y-m-d' => $type->format('date'),
            'Y-m-d H:i:s' => $type->format('date-time'),
            default => $type,
        };
    }

    /**
     * @param  array<int, mixed>  $params
     */
    private static function applyMinConstraint(OpenApiType $type, array $params): OpenApiType
    {
        if (empty($params) || ! is_numeric($params[0])) {
            return $type;
        }

        if ($type instanceof OpenApiStringType || $type instanceof OpenApiArrayType || $type instanceof OpenApiNumberType) {
            $type->setMin((float) $params[0]);
        }

        return $type;
    }

    /**
     * @param  array<int, mixed>  $params
     */
    private static function applyMaxConstraint(OpenApiType $type, array $params): OpenApiType
    {
        if (empty($params) || ! is_numeric($params[0])) {
            return $type;
        }

        if ($type instanceof OpenApiStringType || $type instanceof OpenApiArrayType || $type instanceof OpenApiNumberType) {
            $type->setMax((float) $params[0]);
        }

        return $type;
    }

    /**
     * @param  array<int, mixed>  $params
     */
    private static function applySizeConstraint(OpenApiType $type, array $params): OpenApiType
    {
        $type = self::applyMinConstraint($type, $params);

        return self::applyMaxConstraint($type, $params);
    }

    /**
     * @param  array<int, mixed>  $params
     */
    private static function applyBetweenConstraint(OpenApiType $type, array $params): OpenApiType
    {
        if (count($params) < 2) {
            return $type;
        }

        $type = self::applyMinConstraint($type, [$params[0]]);

        return self::applyMaxConstraint($type, [$params[1]]);
    }

    /**
     * @param  array<int, mixed>  $params
     */
    private static function applyRegexPattern(OpenApiType $type, array $params, ReflectionProperty $property, ?TypeTransformer $diagnosticsFrom): OpenApiType
    {
        $regex = $params[0] ?? null;

        if (! is_string($regex) || ! $type instanceof OpenApiStringType) {
            return $type;
        }

        ['pattern' => $pattern, 'problem' => $problem] = PhpRegex::toPattern($regex);

        if ($problem !== null) {
            $diagnosticsFrom?->context->diagnostics->report(new GenericDiagnostic(DiagnosticSeverity::Warning, self::propertyLabel($property).": {$problem}."));
        }

        return $pattern !== null ? $type->pattern($pattern) : $type;
    }
}
