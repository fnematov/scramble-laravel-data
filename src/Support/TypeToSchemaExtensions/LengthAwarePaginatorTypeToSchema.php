<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeToSchemaExtensions;

use Fnematov\ScrambleLaravelData\Extensions\TypeToSchemaExtension;
use Fnematov\ScrambleLaravelData\Infer;
use Fnematov\ScrambleLaravelData\OpenApiContext;
use Fnematov\ScrambleLaravelData\Support\Generator\Components;
use Fnematov\ScrambleLaravelData\Support\Generator\Response;
use Fnematov\ScrambleLaravelData\Support\Generator\Schema;
use Fnematov\ScrambleLaravelData\Support\Generator\TypeTransformer;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\TypeManagers\LengthAwarePaginatorTypeManager;
use Illuminate\Pagination\LengthAwarePaginator;

class LengthAwarePaginatorTypeToSchema extends TypeToSchemaExtension
{
    use WithCollectedPaginatedItems;

    public function __construct(
        Infer $infer,
        TypeTransformer $openApiTransformer,
        Components $components,
        protected OpenApiContext $openApiContext
    ) {
        parent::__construct($infer, $openApiTransformer, $components);
    }

    public function shouldHandle(Type $type)
    {
        return $type instanceof Generic
            && $type->name === LengthAwarePaginator::class
            && $this->getCollectedType($type);
    }

    /**
     * @param  Generic  $type
     */
    public function toSchema(Type $type)
    {
        if (! $collectedType = $this->getCollectedType($type)) {
            return null;
        }

        $paginatorArray = (new LengthAwarePaginatorTypeManager)->getToArrayType(new ArrayType($collectedType));

        return $this->openApiTransformer->transform($paginatorArray);
    }

    /**
     * @param  Generic  $type
     */
    public function toResponse(Type $type)
    {
        if (! $collectedType = $this->getCollectedType($type)) {
            return null;
        }

        return Response::make(200)
            ->setContent('application/json', Schema::fromType($this->openApiTransformer->transform($type)))
            ->setDescription('Paginated set of `'.$this->openApiContext->references->schemas->uniqueName($collectedType->name).'`');
    }
}
