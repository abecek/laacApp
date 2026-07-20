<?php

declare(strict_types=1);

namespace App\Application\Content\Data;

use Illuminate\Support\HtmlString;

final readonly class ContentBodyPreviewData
{
    public function __construct(
        public HtmlString $html,
        public bool $isTruncated,
    ) {}
}
