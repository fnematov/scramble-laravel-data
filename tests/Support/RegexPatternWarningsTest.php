<?php

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Data;

function regexPatternWarningsTestResult(string $action): mixed
{
    return generateForRoute(fn () => RouteFacade::post("api/regex/{$action}", [RegexPatternWarningsTest_Controller::class, $action]), result: true);
}

function regexPatternWarningsTestMessages(mixed $result): array
{
    return $result->diagnostics()->map(fn ($diagnostic) => $diagnostic->message())->values()->all();
}

it('warns when a PHP regex flag is dropped from a FormRequest pattern', function () {
    $result = regexPatternWarningsTestResult('formRequest');
    $properties = $result->spec(config('scramble.openapi_version'))['components']['schemas']['RegexPatternWarningsTest_Request']['properties'];

    expect($properties['code']['pattern'])->toBe('^[a-z]+$')
        ->and(regexPatternWarningsTestMessages($result))
        ->toContain('code: the PHP regex flag `i` of /^[a-z]+$/i cannot be expressed in an OpenAPI pattern and is dropped, so the documented pattern is stricter or looser than the rule');
});

it('warns when a FormRequest pattern uses a PCRE construct OpenAPI patterns lack, and leaves the pattern out', function () {
    $result = regexPatternWarningsTestResult('formRequest');
    $properties = $result->spec(config('scramble.openapi_version'))['components']['schemas']['RegexPatternWarningsTest_Request']['properties'];

    expect($properties['tail'])->not->toHaveKey('pattern')
        ->and(regexPatternWarningsTestMessages($result))
        ->toContain('tail: the regex /^(?<=x)y$/ uses `(?<=`, which an OpenAPI (ECMA-262) pattern cannot express; the pattern is left out');
});

it('does not warn for the u flag, which an OpenAPI pattern implies', function () {
    $result = regexPatternWarningsTestResult('formRequest');
    $properties = $result->spec(config('scramble.openapi_version'))['components']['schemas']['RegexPatternWarningsTest_Request']['properties'];

    expect($properties['name']['pattern'])->toBe('^\p{L}+$')
        ->and(implode("\n", regexPatternWarningsTestMessages($result)))->not->toContain('name:');
});

it('strips any PHP delimiter from a Data #[Regex] request pattern and warns once about its flag', function () {
    $result = regexPatternWarningsTestResult('data');
    $properties = $result->spec(config('scramble.openapi_version'))['components']['schemas']['RegexPatternWarningsTest_DataRequest']['properties'];
    $messages = regexPatternWarningsTestMessages($result);

    expect($properties['code']['pattern'])->toBe('^[a-z]+$')
        ->and($messages)->toContain('RegexPatternWarningsTest_Data::$code: the PHP regex flag `i` of #^[a-z]+$#i cannot be expressed in an OpenAPI pattern and is dropped, so the documented pattern is stricter or looser than the rule')
        ->and(collect($messages)->filter(fn (string $message) => str_contains($message, '#^[a-z]+$#i')))->toHaveCount(1);
});

it('warns about a dropped flag of a Data #[Regex] attribute in a response schema', function () {
    $result = generateForRoute(fn () => RouteFacade::get('api/regex/show', [RegexPatternWarningsTest_Controller::class, 'show']), result: true);
    $properties = $result->spec(config('scramble.openapi_version'))['components']['schemas']['RegexPatternWarningsTest_Data']['properties'];

    expect($properties['code']['pattern'])->toBe('^[a-z]+$')
        ->and(regexPatternWarningsTestMessages($result))
        ->toContain('RegexPatternWarningsTest_Data::$code: the PHP regex flag `i` of #^[a-z]+$#i cannot be expressed in an OpenAPI pattern and is dropped, so the documented pattern is stricter or looser than the rule');
});

class RegexPatternWarningsTest_Request extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^[a-z]+$/i'],
            'tail' => ['required', 'string', 'regex:/^(?<=x)y$/'],
            'name' => ['required', 'string', 'regex:/^\p{L}+$/u'],
        ];
    }
}

class RegexPatternWarningsTest_Data extends Data
{
    public function __construct(
        #[Regex('#^[a-z]+$#i')]
        public string $code,
    ) {}
}

class RegexPatternWarningsTest_Controller
{
    public function formRequest(RegexPatternWarningsTest_Request $request): void {}

    public function data(RegexPatternWarningsTest_Data $data): void {}

    public function show(): RegexPatternWarningsTest_Data
    {
        return RegexPatternWarningsTest_Data::from([]);
    }
}
