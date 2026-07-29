<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeManagers;

use Fnematov\ScrambleLaravelData\Support\PhpDoc;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayItemType_;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\BooleanType;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerRangeType;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\NullType;
use Fnematov\ScrambleLaravelData\Support\Type\StringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\Union;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @see LengthAwarePaginator
 */
class LengthAwarePaginatorTypeManager
{
    public function getToArrayType(Type $dataType): KeyedArrayType
    {
        return new KeyedArrayType([
            new ArrayItemType_('current_page', new IntegerRangeType(min: 1)),
            new ArrayItemType_('data', $dataType),
            new ArrayItemType_('first_page_url', new Union([new StringType, new NullType])),
            new ArrayItemType_('from', new Union([new IntegerRangeType(min: 1), new NullType])),
            new ArrayItemType_('last_page_url', new Union([new StringType, new NullType])),
            new ArrayItemType_('last_page', new IntegerRangeType(min: 1)),
            tap(new ArrayItemType_('links', new ArrayType), function (ArrayItemType_ $t) {
                $t->setAttribute('docNode', PhpDoc::parse('/** Generated paginator links. */'));
                $linkObject = new KeyedArrayType([
                    new ArrayItemType_('url', new Union([new StringType, new NullType])),
                    new ArrayItemType_('label', new StringType),
                    new ArrayItemType_('active', new BooleanType),
                ]);
                $t->value = new ArrayType($linkObject);
            }),
            new ArrayItemType_('next_page_url', new Union([new StringType, new NullType])),
            tap(new ArrayItemType_('path', new Union([new StringType, new NullType])), function (ArrayItemType_ $t) {
                $t->setAttribute('docNode', PhpDoc::parse('/** Base path for paginator generated URLs. */'));
            }),
            tap(new ArrayItemType_('per_page', new IntegerRangeType(min: 0)), function (ArrayItemType_ $t) {
                $t->setAttribute('docNode', PhpDoc::parse('/** Number of items shown per page. */'));
            }),
            new ArrayItemType_('prev_page_url', new Union([new StringType, new NullType])),
            tap(new ArrayItemType_('to', new Union([new IntegerRangeType(min: 1), new NullType])), function (ArrayItemType_ $t) {
                $t->setAttribute('docNode', PhpDoc::parse('/** Number of the last item in the slice. */'));
            }),
            tap(new ArrayItemType_('total', new IntegerRangeType(min: 0)), function (ArrayItemType_ $t) {
                $t->setAttribute('docNode', PhpDoc::parse('/** Total number of items being paginated. */'));
            }),
        ]);
    }
}
