<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions;

use Fnematov\ScrambleLaravelData\Extensions\OperationExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Operation;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\RouteInfo;
use Fnematov\ScrambleLaravelData\Support\Type\FunctionType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralBooleanType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\TemplateType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelData\Data;

/**
 * This extension is responsible for adding exceptions to the method return type
 * that may happen when an app navigates to the route.
 */
class ErrorResponsesExtension extends OperationExtension
{
    public function handle(Operation $operation, RouteInfo $routeInfo)
    {
        if (! $methodType = $routeInfo->getActionType()) {
            return;
        }

        $this->attachNotFoundException($operation, $methodType);
        $this->attachAuthorizationException($routeInfo, $methodType);
        $this->attachAuthenticationException($routeInfo, $methodType);
        $this->attachThrottleException($routeInfo, $methodType);
        $this->attachCustomRequestExceptions($methodType);
        $this->attachDataValidationException($methodType);
    }

    private function attachNotFoundException(Operation $operation, FunctionType $methodType)
    {
        $hasModelParams = collect($operation->parameters)
            ->contains(function (Parameter $parameter) {
                return $parameter->in === 'path'
                    && $parameter->schema->type->getAttribute('isModelId') === true;
            });

        if (! $hasModelParams) {
            return;
        }

        $methodType->exceptions = [
            ...$methodType->exceptions,
            new ObjectType(ModelNotFoundException::class),
        ];
    }

    private function attachAuthorizationException(RouteInfo $routeInfo, FunctionType $methodType)
    {
        if (! collect($routeInfo->route->gatherMiddleware())->contains(fn ($m) => is_string($m) && Str::startsWith($m, ['can:', Authorize::class.':']))) {
            return;
        }

        if (collect($methodType->exceptions)->contains(fn (Type $e) => $e->isInstanceOf(AuthorizationException::class))) {
            return;
        }

        $methodType->exceptions = [
            ...$methodType->exceptions,
            new ObjectType(AuthorizationException::class),
        ];
    }

    private function attachAuthenticationException(RouteInfo $routeInfo, FunctionType $methodType)
    {
        if (count($routeInfo->phpDoc()->getTagsByName('@unauthenticated'))) {
            return;
        }

        $isAuthMiddleware = fn ($m) => is_string($m) && (in_array($m, ['auth', Authenticate::class]) || Str::startsWith($m, ['auth:', Authenticate::class.':']));

        if (! collect($routeInfo->route->gatherMiddleware())->contains($isAuthMiddleware)) {
            return;
        }

        if (collect($methodType->exceptions)->contains(fn (Type $e) => $e->isInstanceOf(AuthenticationException::class))) {
            return;
        }

        $methodType->exceptions = [
            ...$methodType->exceptions,
            new ObjectType(AuthenticationException::class),
        ];
    }

    private function attachThrottleException(RouteInfo $routeInfo, FunctionType $methodType)
    {
        $isThrottleMiddleware = fn ($m) => is_string($m) && (in_array($m, ['throttle', ThrottleRequests::class]) || Str::startsWith($m, ['throttle:', ThrottleRequests::class.':']));

        if (! collect($routeInfo->route->gatherMiddleware())->contains($isThrottleMiddleware)) {
            return;
        }

        if (collect($methodType->exceptions)->contains(fn (Type $e) => $e->isInstanceOf(ThrottleRequestsException::class))) {
            return;
        }

        $methodType->exceptions = [
            ...$methodType->exceptions,
            new ObjectType(ThrottleRequestsException::class),
        ];
    }

    /**
     * laravel-data validates a Data argument (body or query) before the action runs and answers 422 on failure.
     */
    private function attachDataValidationException(FunctionType $methodType): void
    {
        $takesData = collect($methodType->arguments)->contains(
            fn (Type $argument) => ($argument instanceof TemplateType ? $argument->is : $argument)?->isInstanceOf(Data::class) ?? false,
        );

        if (! $takesData || collect($methodType->exceptions)->contains(fn (Type $e) => $e->isInstanceOf(ValidationException::class))) {
            return;
        }

        $methodType->exceptions = [
            ...$methodType->exceptions,
            new ObjectType(ValidationException::class),
        ];
    }

    private function attachCustomRequestExceptions(FunctionType $methodType)
    {
        if (! $formRequest = collect($methodType->arguments)->first(fn (Type $arg) => $arg->isInstanceOf(FormRequest::class))) {
            return;
        }

        $formRequest = $formRequest instanceof ObjectType
            ? $formRequest
            : ($formRequest instanceof TemplateType ? $formRequest->is : null);

        if (! $formRequest) {
            return;
        }

        $formRequest = $this->infer->analyzeClass($formRequest->name);

        if (
            $formRequest->hasMethodDefinition('rules')
            || $formRequest->hasMethodDefinition('after')
        ) {
            $methodType->exceptions = [
                ...$methodType->exceptions,
                new ObjectType(ValidationException::class),
            ];
        }

        if ($formRequest->hasMethodDefinition('authorize')) {
            $authorizeReturnType = $formRequest->getMethodCallType('authorize');
            if (
                (! $authorizeReturnType instanceof LiteralBooleanType)
                || $authorizeReturnType->value !== true
            ) {
                $methodType->exceptions = [
                    ...$methodType->exceptions,
                    new ObjectType(AuthorizationException::class),
                ];
            }
        }
    }
}
