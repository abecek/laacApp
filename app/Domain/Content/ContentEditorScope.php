<?php

declare(strict_types=1);

namespace App\Domain\Content;

enum ContentEditorScope
{
    case Posts;
    case Pages;
}
