<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\Server;

use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;

final class PublicServerRulesController extends PublicThemeController
{
    /**
     * Render the public Server Rules placeholder before versioned consent storage exists.
     */
    public function __invoke(ResolveThemeView $themeViews): View
    {
        return $this->renderThemePage($themeViews, 'server.rules');
    }
}
