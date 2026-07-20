<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Content;

use App\Application\Content\SitemapConfiguration;
use Illuminate\Http\Response;

class PublicRobotsController
{
    /** Advertise the configured absolute sitemap URL without trusting the incoming Host header. */
    public function __invoke(SitemapConfiguration $sitemap): Response
    {
        $lines = [
            'User-agent: *',
            'Disallow:',
        ];

        if ($sitemap->enabled()) {
            $lines[] = 'Sitemap: '.$sitemap->publicUrl();
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
