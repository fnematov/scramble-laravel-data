<?php

namespace Spatie\QueryBuilder\Exceptions;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

abstract class InvalidQuery extends HttpException {}

class InvalidFilterQuery extends InvalidQuery
{
    public function __construct()
    {
        parent::__construct(Response::HTTP_BAD_REQUEST, 'Requested filter(s) are not allowed.');
    }
}

class InvalidSortQuery extends InvalidQuery
{
    public function __construct()
    {
        parent::__construct(Response::HTTP_BAD_REQUEST, 'Requested sort(s) are not allowed.');
    }
}

class InvalidIncludeQuery extends InvalidQuery
{
    public function __construct()
    {
        parent::__construct(Response::HTTP_BAD_REQUEST, 'Requested include(s) are not allowed.');
    }
}

class InvalidFieldQuery extends InvalidQuery
{
    public function __construct()
    {
        parent::__construct(Response::HTTP_BAD_REQUEST, 'Requested field(s) are not allowed.');
    }
}
