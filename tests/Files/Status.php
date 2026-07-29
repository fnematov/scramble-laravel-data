<?php

namespace Fnematov\ScrambleLaravelData\Tests\Files;

enum Status: string
{
    case DRAFT = 'draft';
    case PUBLISHED = 'published';
    case ARCHIVED = 'archived';
}
