<?php

declare(strict_types=1);

namespace App\Application\Localization;

use Illuminate\Http\Request;

final readonly class GuildLocalizedQuery
{
    /**
     * Preserve only bounded public guild filters when switching languages.
     *
     * @return array<string, int|string>
     */
    public function forRequest(Request $request, ?string $routeName): array
    {
        if (! in_array($routeName, ['guilds.index', 'guilds.show'], true)) {
            return [];
        }
        $query = [];
        $search = $request->query('q');
        $size = $request->query('per_page');
        if ($routeName === 'guilds.index' && is_string($search) && mb_strlen($search) <= 64) {
            $query['q'] = $search;
        }
        if (is_scalar($size) && filter_var($size, FILTER_VALIDATE_INT) !== false
            && in_array((int) $size, [25, 50, 100], true)) {
            $query['per_page'] = (int) $size;
        }

        return $query;
    }
}
