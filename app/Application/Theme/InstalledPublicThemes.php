<?php

declare(strict_types=1);

namespace App\Application\Theme;

final class InstalledPublicThemes
{
    public const string NAME_PATTERN = '[A-Za-z0-9_-]+';

    public function has(string $theme): bool
    {
        return preg_match('/^'.self::NAME_PATTERN.'$/D', $theme) === 1
            && is_dir(resource_path('views/themes/'.$theme));
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_values(array_filter(
            array_map(basename(...), glob(resource_path('views/themes/*'), GLOB_ONLYDIR) ?: []),
            $this->has(...),
        ));
    }
}
