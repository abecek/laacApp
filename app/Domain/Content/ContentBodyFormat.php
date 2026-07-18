<?php

declare(strict_types=1);

namespace App\Domain\Content;

enum ContentBodyFormat: string
{
    case PlainText = 'plain_text';
    case Html = 'html';
}
