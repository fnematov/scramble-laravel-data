<?php

namespace Fnematov\ScrambleLaravelData\Support\JsonResource;

use Fnematov\ScrambleLaravelData\Attributes\WithRelations;
use Fnematov\ScrambleLaravelData\Infer\Contracts\Index;
use Fnematov\ScrambleLaravelData\Infer\Scope\GlobalScope;
use Fnematov\ScrambleLaravelData\Infer\Services\ReferenceTypeResolver;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayItemType_;
use Fnematov\ScrambleLaravelData\Support\Type\Generic;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\Literal\LiteralStringType;
use Fnematov\ScrambleLaravelData\Support\Type\ObjectType;
use Fnematov\ScrambleLaravelData\Support\Type\Reference\MethodCallReferenceType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\TypeWalker;
use Fnematov\ScrambleLaravelData\Support\Type\UnknownType;
use Illuminate\Http\Resources\Json\JsonResource;

class AppliesWithRelationsAttributes
{
    use ResolvesModelFromJsonResourceInstance;

    public function __construct(private Index $index) {}

    /**
     * @param  list<WithRelations>  $attributes
     */
    public function apply(Type $type, array $attributes): Type
    {
        if (! $attributes) {
            return $type;
        }

        return (new TypeWalker)->map($type, function (Type $t) use ($attributes) {
            if (! $t instanceof ObjectType || ! $t->isInstanceOf(JsonResource::class)) {
                return $t;
            }

            foreach ($attributes as $attribute) {
                if ($t->name !== $attribute->class) {
                    continue;
                }

                if (! $t instanceof Generic) {
                    $t = new Generic($t->name, [new UnknownType]);
                }

                $t = $this->withRelations($t, $attribute->relations);
            }

            return $t;
        });
    }

    /**
     * @param  list<string>  $relations
     */
    private function withRelations(Generic $resourceType, array $relations): Generic
    {
        $modelType = $this->resolveModelFromJsonResourceInstance($resourceType, $this->index);

        if (! $modelType) {
            return $resourceType;
        }

        $resourceType->templateTypes[0] = ReferenceTypeResolver::getInstance()->resolve(
            new GlobalScope,
            new MethodCallReferenceType(
                $modelType,
                'load',
                [
                    new KeyedArrayType(
                        array_map(
                            fn (string $relation) => new ArrayItemType_(null, new LiteralStringType($relation)),
                            $relations,
                        ),
                        isList: true,
                    ),
                ],
            ),
        );

        return $resourceType;
    }
}
