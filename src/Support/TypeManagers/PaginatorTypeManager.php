<?php

namespace Fnematov\ScrambleLaravelData\Support\TypeManagers;

use Fnematov\ScrambleLaravelData\Support\PhpDoc;
use Fnematov\ScrambleLaravelData\Support\Type\ArrayItemType_;
use Fnematov\ScrambleLaravelData\Support\Type\IntegerRangeType;
use Fnematov\ScrambleLaravelData\Support\Type\KeyedArrayType;
use Fnematov\ScrambleLaravelData\Support\Type\NullType;
use Fnematov\ScrambleLaravelData\Support\Type\StringType;
use Fnematov\ScrambleLaravelData\Support\Type\Type;
use Fnematov\ScrambleLaravelData\Support\Type\Union;
use Illuminate\Pagination\Paginator;

/**
 * @see Paginator
 */
class PaginatorTypeManager
{
    public function getToArrayType(Type $dataType): KeyedArrayType
    {
        return new KeyedArrayType([
            new ArrayItemType_('current_page', new IntegerRangeType(min: 1)),
            new ArrayItemType_('data', $dataType),
            new ArrayItemType_('first_page_url', new Union([new StringType, new NullType])),
            new ArrayItemType_('from', new Union([new IntegerRangeType(min: 1), new NullType])),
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
        ]);
    }
}
