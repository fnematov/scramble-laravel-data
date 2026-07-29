<?php

use Fnematov\ScrambleLaravelData\Extensions\ExceptionToResponseExtension;
use Fnematov\ScrambleLaravelData\GeneratorConfig;
use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\ExceptionToResponseExtensions\AuthenticationExceptionToResponseExtension;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\OpenApi;
use Fnematov\ScrambleLaravelData\Support\Generator\Reference;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\Types as OpenApiTypes;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->components = new Components;
    $this->context = new OpenApiContext((new OpenApi('3.1.0'))->setComponents($this->components), new GeneratorConfig);
});

it('correctly overrides default extension when custom extension exists', function () {
    $type = new ObjectType(AuthenticationException::class);

    $transformer = new TypeTransformer($infer = app(Infer::class), $this->context, [], [
        AuthenticationExceptionToResponseExtension::class,
        CustomAuthenticationExceptionToResponseExtension::class,
    ]);
    $extension = new CustomAuthenticationExceptionToResponseExtension($infer, $transformer, $this->components);

    expect($extension->toResponse($type)->toArray())->toMatchArray($transformer->toResponse($type)->resolve()->toArray());
});

class CustomAuthenticationExceptionToResponseExtension extends ExceptionToResponseExtension
{
    public function shouldHandle(Type $type)
    {
        return $type instanceof ObjectType
               && $type->isInstanceOf(AuthenticationException::class);
    }

    public function toResponse(Type $type)
    {
        return Response::make(401)
            ->setDescription('Custom Unauthenticated')
            ->setContent(
                'application/json',
                Schema::fromType((new OpenApiTypes\ObjectType)),
            );
    }

    public function reference(ObjectType $type)
    {
        return new Reference('responses', Str::start($type->name, '\\'), $this->components);
    }
}
