<?php

use Fnematov\ScrambleLaravelData\Configuration\ParametersExtractors;
use Fnematov\ScrambleLaravelData\Generator;
use Fnematov\ScrambleLaravelData\Scramble;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\FormRequestParametersExtractor;
use Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor\PathParametersExtractor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\Lazy;
use Spatie\LaravelData\Optional;

function repeatedGenerationTestDocument(): array
{
    return app(Generator::class)(Scramble::getGeneratorConfig(Scramble::DEFAULT_API));
}

beforeEach(function () {
    RouteFacade::get('api/repeated/orders', [RepeatedGenerationTest_Controller::class, 'index']);
    RouteFacade::post('api/repeated/orders', [RepeatedGenerationTest_Controller::class, 'store']);
    RouteFacade::get('api/repeated/orders/{order}', [RepeatedGenerationTest_Controller::class, 'show']);
    RouteFacade::delete('api/repeated/orders/{order}', [RepeatedGenerationTest_Controller::class, 'destroy']);
    RouteFacade::put('api/repeated/orders/{order}', [RepeatedGenerationTest_Controller::class, 'update']);
});

it('generates the same document twice in one container', function () {
    Scramble::routes(fn (Route $route) => str_starts_with($route->uri, 'api/repeated'));

    $first = repeatedGenerationTestDocument();
    $second = repeatedGenerationTestDocument();

    expect(json_encode($second))->toBe(json_encode($first));
});

it('generates a document unchanged by another document generated in between', function () {
    Scramble::routes(fn (Route $route) => str_starts_with($route->uri, 'api/repeated'));
    $first = repeatedGenerationTestDocument();

    Scramble::routes(fn (Route $route) => $route->uri === 'api/repeated/orders/{order}');
    $narrow = repeatedGenerationTestDocument();

    Scramble::routes(fn (Route $route) => str_starts_with($route->uri, 'api/repeated'));
    $second = repeatedGenerationTestDocument();

    expect($narrow['paths'])->toHaveCount(1)
        ->and(json_encode($second))->toBe(json_encode($first));
});

it('keeps no list of Data classes between documents', function () {
    RouteFacade::post('api/repeated/rules', [RepeatedGenerationTest_Controller::class, 'withRules']);

    $withoutDataExtractor = Scramble::registerApi('repeated-plain')
        ->routes(fn (Route $route) => $route->uri === 'api/repeated/rules')
        ->withParametersExtractors(fn (ParametersExtractors $extractors) => $extractors->use([
            PathParametersExtractor::class,
            FormRequestParametersExtractor::class,
        ]));
    Scramble::routes(fn (Route $route) => $route->uri === 'api/repeated/rules');

    $before = app(Generator::class)($withoutDataExtractor);
    repeatedGenerationTestDocument();
    $after = app(Generator::class)($withoutDataExtractor);

    expect(json_encode($after))->toBe(json_encode($before));
});

class RepeatedGenerationTest_RulesData extends Data
{
    public function __construct(
        public string $code,
    ) {}

    public static function rules(): array
    {
        return ['code' => ['required', 'string', 'size:6']];
    }
}

class RepeatedGenerationTest_LineData extends Data
{
    public function __construct(
        public string $sku,
        public int $quantity,
        public ?RepeatedGenerationTest_LineData $parent = null,
    ) {}
}

class RepeatedGenerationTest_OrderData extends Data
{
    public function __construct(
        public int $id,
        /** @var array{note: string, tags: list<string>} */
        public array $meta,
        #[DataCollectionOf(RepeatedGenerationTest_LineData::class)]
        public DataCollection $lines,
        public Lazy|RepeatedGenerationTest_LineData $highlight,
        public Optional|string $comment,
    ) {}
}

class RepeatedGenerationTest_DestroyRequest extends FormRequest
{
    public function rules(): array
    {
        return ['password' => ['required', 'string']];
    }
}

class RepeatedGenerationTest_UpdateRequest extends FormRequest
{
    public function rules(): array
    {
        return ['comment' => ['nullable', 'string', 'max:200']];
    }
}

class RepeatedGenerationTest_Controller
{
    /** @return array<int, RepeatedGenerationTest_OrderData> */
    public function index(): array
    {
        return [];
    }

    public function store(RepeatedGenerationTest_OrderData $data): RepeatedGenerationTest_OrderData
    {
        return $data;
    }

    public function show(int $order): RepeatedGenerationTest_OrderData
    {
        return RepeatedGenerationTest_OrderData::from([]);
    }

    public function destroy(int $order, RepeatedGenerationTest_DestroyRequest $request): void {}

    public function withRules(RepeatedGenerationTest_RulesData $data): void {}

    public function update(int $order, RepeatedGenerationTest_UpdateRequest $request): RepeatedGenerationTest_OrderData
    {
        return RepeatedGenerationTest_OrderData::from([]);
    }
}
