<?php

declare(strict_types=1);

namespace App\Application\Content;

use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Throwable;

final readonly class ContentMediaHtmlNormalizer
{
    public function __construct(
        private ContentMediaConfiguration $mediaConfig,
        private FilesystemFactory $filesystems,
    ) {}

    /**
     * Rebuild public image URLs from managed storage paths and discard unmanaged image markup.
     *
     * @throws Throwable
     */
    public function normalize(string $html): string
    {
        $normalized = preg_replace_callback(
            '/<img\b[^>]*\/?\s*>/i',
            function (array $matches): string {
                $tag = $matches[0];
                $path = $this->dataId($tag);

                if ($path === null || ! $this->mediaConfig->managesPath($path)) {
                    return '';
                }

                $tagWithoutSource = preg_replace('/\s+src\s*=\s*(["\']).*?\1/i', '', $tag) ?? $tag;
                $url = $this->filesystems->disk($this->mediaConfig->disk())->url($path);
                $escapedUrl = htmlspecialchars($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return preg_replace('/^<img\b/i', '<img src="'.$escapedUrl.'"', $tagWithoutSource, 1) ?? '';
            },
            $html,
        );

        return $normalized ?? '';
    }

    private function dataId(string $tag): ?string
    {
        if (preg_match('/\bdata-id\s*=\s*(["\'])(.*?)\1/i', $tag, $matches) !== 1) {
            return null;
        }

        return html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
