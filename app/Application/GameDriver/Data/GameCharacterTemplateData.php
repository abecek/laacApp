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
     * @param  array<string, string>  $imgSrcBySex  Optional female/male overrides; imgSrc remains the shared fallback.
     *
     * @throws RuntimeException If configured presentation exceeds bounds or uses an unsafe image path.
     */
    public function __construct(
        public string $label,
        public ?string $description = null,
        public ?string $imgSrc = null,
        public array $imgSrcBySex = [],
    ) {
        if (trim($label) === '' || mb_strlen($label) > 100
            || ($description !== null && mb_strlen($description) > 2000)) {
            throw new RuntimeException('Invalid starter label or description.');
        }
        $this->validateImageSources();
    }

    /** Resolve the selected sex without falling back to the opposite sex's image. */
    public function imageForSex(int $sex): ?string
    {
        $key = match ($sex) {
            0 => 'female',
            1 => 'male',
            default => null,
        };

        return $key === null ? null : ($this->imgSrcBySex[$key] ?? $this->imgSrc);
    }

    /**
     * Apply the same path allowlist to shared images and each explicitly supported sex override.
     *
     * @throws RuntimeException If a presentation image uses an unsafe path or an unknown sex key.
     */
    private function validateImageSources(): void
    {
        if ($this->imgSrc !== null && ! $this->validImagePath($this->imgSrc)) {
            throw new RuntimeException('Starter images must use a local public image path.');
        }
        foreach ($this->imgSrcBySex as $sex => $path) {
            if (! in_array($sex, ['female', 'male'], true) || ! is_string($path) || ! $this->validImagePath($path)) {
                throw new RuntimeException('Starter sex-specific images must use female/male keys and local paths.');
            }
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
