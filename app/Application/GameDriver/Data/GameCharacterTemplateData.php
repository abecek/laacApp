<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Data;

use RuntimeException;

final readonly class GameCharacterTemplateData
{
    /**
     * Public starter presentation only: never expose private source fields, sample IDs or equipment attributes.
     * Descriptions are plain text; images must use local public asset paths, never remote or executable URLs.
     *
     * @throws RuntimeException If configured presentation exceeds bounds or uses an unsafe image path.
     */
    public function __construct(
        public string $label,
        public ?string $description = null,
        public ?string $imgSrc = null,
    ) {
        if (trim($label) === '' || mb_strlen($label) > 100
            || ($description !== null && mb_strlen($description) > 2000)) {
            throw new RuntimeException('Invalid starter label or description.');
        }
        if ($imgSrc !== null && ! $this->validImagePath($imgSrc)) {
            throw new RuntimeException('Starter images must use a local public image path.');
        }
    }

    /** Allow common raster assets while rejecting hosts, schemes, traversal, queries and encoded path tricks. */
    private function validImagePath(string $path): bool
    {
        return strlen($path) <= 512 && ! str_contains($path, '//')
            && preg_match('~^/?[a-zA-Z0-9][a-zA-Z0-9_./-]*\.(png|gif|webp|jpe?g|avif)$~iD', $path) === 1
            && preg_match('~(^|/)\.{1,2}(/|$)~', $path) === 0;
    }
}
