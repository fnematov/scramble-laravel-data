<?php

namespace Fnematov\ScrambleLaravelData\Support\OperationExtensions\ParameterExtractor;

use Fnematov\ScrambleLaravelData\Support\Generator\MissingValue;
use Fnematov\ScrambleLaravelData\Support\Generator\Parameter;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;

class InferredParameter
{
    /**
     * @param  array<array-key, scalar>|scalar|null|MissingValue  $default
     */
    public function __construct(
        public string $name,
        public ?string $description = null,
        public Type $type = new UnknownType,
        public mixed $default = new MissingValue,
    ) {}

    public function toOpenApiParameter(TypeTransformer $transformer): Parameter
    {
        $parameter = Parameter::make($this->name, 'query'/* @todo: this is just a temp solution */)
            ->description($this->description ?: '')
            ->setSchema(Schema::fromType(
                $transformer
                    ->transform($this->type)
                    ->default($this->default)
            ));

        if ($this->type->getAttribute('isFlat')) {
            $parameter->setAttribute('isFlat', true);
        }

        if ($this->type->getAttribute('isInQuery')) {
            $parameter->setAttribute('isInQuery', true);
        }

        return $parameter;
    }
}
