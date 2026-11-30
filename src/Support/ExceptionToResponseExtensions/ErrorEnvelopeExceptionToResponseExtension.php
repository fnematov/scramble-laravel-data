<?php

namespace Fnematov\ScrambleLaravelData\Support\ExceptionToResponseExtensions;

use Fnematov\ScrambleLaravelData\Contracts\ErrorClassifier;
use Fnematov\ScrambleLaravelData\Contracts\ErrorEnvelope;
use Fnematov\ScrambleLaravelData\Extensions\ExceptionToResponseExtension;
use Fnematov\ScrambleLaravelData\Support\Errors\ErrorClassification;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\ObjectType as OpenApiObjectType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\StringType;
use Fnematov\ScrambleLaravelData\Support\Generator\Types\Type as OpenApiType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Throwable;

/**
 * With `scramble.errors.classifier` set, every exception it classifies is documented as the response
 * component `components.responses.<code>`, whose body is `scramble.errors.envelope`. An exception it
 * cannot classify keeps Scramble's own response (`unclassified` = `default`) or is left out (`omit`).
 */
class ErrorEnvelopeExceptionToResponseExtension extends ExceptionToResponseExtension
{
    public function shouldHandle(Type $type): bool
    {
        if (! $type instanceof ObjectType || ! $type->isInstanceOf(Throwable::class) || ! $this->classifier()) {
            return false;
        }

        return $this->classify($type) !== null || $this->setting('unclassified', 'default') === 'omit';
    }

    public function reference(ObjectType $type): ?Reference
    {
        $classification = $this->classify($type);

        return $classification ? new Reference('responses', $classification->code, $this->components) : null;
    }

    public function toResponse(Type $type): ?Response
    {
        $classification = $type instanceof ObjectType ? $this->classify($type) : null;

        if (! $classification) {
            return null;
        }

        $response = Response::json($classification->status, $classification->description ?? '`'.$classification->code.'`', $this->envelope());

        foreach ($classification->headers as $name => $header) {
            $response->addHeader($name, $header);
        }

        return $response;
    }

    private function classify(ObjectType $type): ?ErrorClassification
    {
        return $this->classifier()?->classify($type);
    }

    private function classifier(): ?ErrorClassifier
    {
        $classifier = $this->setting('classifier');

        if (is_string($classifier) && class_exists($classifier)) {
            $classifier = app($classifier);
        }

        return $classifier instanceof ErrorClassifier ? $classifier : null;
    }

    private function envelope(): OpenApiType
    {
        $envelope = $this->setting('envelope');

        if (is_string($envelope) && is_a($envelope, ErrorEnvelope::class, true)) {
            /** @var ErrorEnvelope $instance */
            $instance = app($envelope);

            if (! $this->components->hasSchema($instance->name())) {
                $this->components->addSchema($instance->name(), Schema::fromType($instance->schema()));
            }

            return new Reference('schemas', $instance->name(), $this->components);
        }

        if (is_string($envelope) && class_exists($envelope)) {
            return $this->openApiTransformer->transform(new ObjectType($envelope));
        }

        return OpenApiObjectType::make(['message' => new StringType], ['message']);
    }

    private function setting(string $key, mixed $default = null): mixed
    {
        return $this->openApiTransformer->context->config->get("errors.{$key}", config("scramble.errors.{$key}", $default));
    }
}
