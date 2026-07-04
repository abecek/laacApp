<?php

declare(strict_types=1);

namespace App\Application\Admin;

class AdminPanelPath
{
    private const FALLBACK_PATH = 'admin';

    /**
     * Return the normalized single-segment path used by every Filament admin route.
     */
    public function path(): string
    {
        return $this->normalize(config('admin.panel_path'));
    }

    /**
     * Normalize user-provided admin paths without treating obscurity as real authorization.
     */
    public function normalize(mixed $rawPath): string
    {
        if (! is_string($rawPath)) {
            return self::FALLBACK_PATH;
        }

        $normalizedPath = trim($rawPath);
        $normalizedPath = trim($normalizedPath, '/');

        if ($normalizedPath === '') {
            return self::FALLBACK_PATH;
        }

        if (preg_match('/^[A-Za-z0-9_-]+$/', $normalizedPath) !== 1) {
            return self::FALLBACK_PATH;
        }

        return $normalizedPath;
    }
}
