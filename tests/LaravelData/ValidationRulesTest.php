<?php

use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Attributes\MergeValidationRules;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

it('documents the rules() of a request Data', function () {
    $schema = generateForRoute(fn () => RouteFacade::post('api/rules/signup', [ValidationRulesTest_Controller::class, 'signup']))['components']['schemas']['ValidationRulesTest_SignupDataRequest'];

    expect($schema['properties']['nick'])->toBe(['type' => 'string', 'maxLength' => 5.0])
        ->and($schema['properties']['email'])->toBe(['type' => 'string', 'format' => 'email'])
        ->and($schema['required'])->toBe(['email']);
});

it('documents rules() merged with the inferred rules', function () {
    $schema = generateForRoute(fn () => RouteFacade::post('api/rules/adult', [ValidationRulesTest_Controller::class, 'adult']))['components']['schemas']['ValidationRulesTest_AdultDataRequest'];

    expect($schema['properties']['age'])->toBe(['type' => 'integer', 'minimum' => 18.0])
        ->and($schema['required'])->toBe(['age']);
});

it('keeps the type based schema when rules() cannot be resolved', function () {
    $schema = generateForRoute(fn () => RouteFacade::post('api/rules/broken', [ValidationRulesTest_Controller::class, 'broken']))['components']['schemas']['ValidationRulesTest_BrokenRulesDataRequest'];

    expect($schema['properties']['code'])->toBe(['type' => 'string'])
        ->and($schema['required'])->toBe(['code']);
});

it('reports a warning when rules() cannot be resolved', function () {
    $result = generateForRoute(fn () => RouteFacade::post('api/rules/broken', [ValidationRulesTest_Controller::class, 'broken']), result: true);

    $warnings = $result->diagnostics()->map(fn ($diagnostic) => $diagnostic->message())->values()->all();

    expect($warnings)->toContain('ValidationRulesTest_BrokenRulesData: the validation rules could not be resolved without a request (Needs a request.); the request schema follows the property types only');
});

class ValidationRulesTest_SignupData extends Data
{
    public function __construct(
        public string|Optional $nick,
        public string $email,
    ) {}

    public static function rules(): array
    {
        return [
            'nick' => ['sometimes', 'string', 'max:5'],
            'email' => ['required', 'email'],
        ];
    }
}

#[MergeValidationRules]
class ValidationRulesTest_AdultData extends Data
{
    public function __construct(
        public int $age,
    ) {}

    public static function rules(): array
    {
        return ['age' => ['min:18']];
    }
}

class ValidationRulesTest_BrokenRulesData extends Data
{
    public function __construct(
        public string $code,
    ) {}

    public static function rules(): array
    {
        throw new RuntimeException('Needs a request.');
    }
}

class ValidationRulesTest_Controller
{
    public function signup(ValidationRulesTest_SignupData $data): void {}

    public function adult(ValidationRulesTest_AdultData $data): void {}

    public function broken(ValidationRulesTest_BrokenRulesData $data): void {}
}
