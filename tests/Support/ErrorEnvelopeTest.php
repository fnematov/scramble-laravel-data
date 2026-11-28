<?php

use Fnematov\ScrambleLaravelData\Contracts\ErrorClassifier;
use Fnematov\ScrambleLaravelData\Contracts\ErrorEnvelope;
use Fnematov\ScrambleLaravelData\Support\Errors\ErrorClassification;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\Header;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\IntegerType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType as OpenApiObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type as OpenApiType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Route as RouteFacade;
use Spatie\LaravelData\Data;

beforeEach(function () {
    config()->set('scramble.errors', [
        'envelope' => ErrorEnvelopeTest_EnvelopeData::class,
        'classifier' => ErrorEnvelopeTest_Classifier::class,
        'unclassified' => 'default',
    ]);
});

function errorEnvelopeTestDocument(): array
{
    return generateForRoute(fn () => RouteFacade::get('api/errors', [ErrorEnvelopeTest_Controller::class, 'show']));
}

it('documents a classified error as a response component carrying the envelope', function () {
    $openApi = errorEnvelopeTestDocument();

    expect($openApi['paths']['/errors']['get']['responses']['403'])->toBe(['$ref' => '#/components/responses/forbidden'])
        ->and($openApi['components']['responses']['forbidden'])->toBe([
            'description' => '`forbidden`',
            'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ErrorEnvelopeTest_EnvelopeData']]],
        ]);
});

it('adds the headers of a classification', function () {
    expect(errorEnvelopeTestDocument()['components']['responses']['rate_limited']['headers'])->toBe([
        'Retry-After' => ['description' => 'Seconds to wait.', 'required' => true, 'schema' => ['type' => 'integer']],
    ]);
});

it('keeps the default response of an error the classifier does not know', function () {
    expect(errorEnvelopeTestDocument()['paths']['/errors']['get']['responses'])->toHaveKey('409');
});

it('leaves out an error the classifier does not know when unclassified errors are omitted', function () {
    config()->set('scramble.errors.unclassified', 'omit');

    expect(errorEnvelopeTestDocument()['paths']['/errors']['get']['responses'])->not->toHaveKey('409');
});

it('registers an envelope given as a schema', function () {
    config()->set('scramble.errors.envelope', ErrorEnvelopeTest_SchemaEnvelope::class);

    $openApi = errorEnvelopeTestDocument();

    expect($openApi['components']['schemas']['ErrorEnvelope'])->toMatchArray(['type' => 'object', 'required' => ['message', 'error_code']])
        ->and($openApi['components']['responses']['forbidden']['content']['application/json']['schema'])
        ->toBe(['$ref' => '#/components/schemas/ErrorEnvelope']);
});

it('adds a response to an operation only once', function () {
    $components = new Components;
    $operation = new Operation('get');
    $failure = new Reference('responses', 'forbidden', $components);

    $operation->addResponseOnce($failure)
        ->addResponseOnce(new Reference('responses', 'forbidden', $components))
        ->addResponseOnce(Response::json(200, 'OK', new StringType))
        ->addResponseOnce(Response::json(200, 'OK', new StringType));

    expect($operation->responses)->toHaveCount(2);
});

class ErrorEnvelopeTest_EnvelopeData extends Data
{
    public function __construct(public string $message, public string $error_code) {}
}

class ErrorEnvelopeTest_SchemaEnvelope implements ErrorEnvelope
{
    public function name(): string
    {
        return 'ErrorEnvelope';
    }

    public function schema(): OpenApiType
    {
        return OpenApiObjectType::make(['message' => new StringType, 'error_code' => new StringType], ['message', 'error_code']);
    }
}

class ErrorEnvelopeTest_RateLimited extends RuntimeException {}

class ErrorEnvelopeTest_Conflict extends Symfony\Component\HttpKernel\Exception\ConflictHttpException {}

class ErrorEnvelopeTest_Classifier implements ErrorClassifier
{
    public function classify(ObjectType $exception): ?ErrorClassification
    {
        return match (true) {
            $exception->isInstanceOf(AuthorizationException::class) => new ErrorClassification(403, 'forbidden'),
            $exception->isInstanceOf(ErrorEnvelopeTest_RateLimited::class) => new ErrorClassification(429, 'rate_limited', headers: [
                'Retry-After' => new Header(description: 'Seconds to wait.', required: true, schema: Schema::fromType(new IntegerType)),
            ]),
            default => null,
        };
    }
}

class ErrorEnvelopeTest_Controller
{
    public function show(int $mode)
    {
        if ($mode === 1) {
            throw new AuthorizationException;
        }

        if ($mode === 2) {
            throw new ErrorEnvelopeTest_RateLimited;
        }

        if ($mode === 3) {
            throw new ErrorEnvelopeTest_Conflict;
        }

        return [];
    }
}
