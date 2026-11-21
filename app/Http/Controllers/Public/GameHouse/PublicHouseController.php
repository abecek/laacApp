<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\GameHouse;

use App\Application\GameHouse\HouseConfiguration;
use App\Application\GameHouse\HouseQueries;
use App\Application\GameHouse\ReadHouseOwnership;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use InvalidArgumentException;

final class PublicHouseController extends PublicThemeController
{
    public function index(ResolveThemeView $themes, HouseConfiguration $configuration): View
    {
        abort_unless($configuration->isEnabled(), 404);

        return $this->renderThemePage($themes, 'houses.index');
    }

    /**
     * Never disclose houses belonging to another configured profile or missing from a successful snapshot.
     *
     * @throws ModelNotFoundException If no current scoped house matches the identifier.
     * @throws QueryException If the local publication cannot be read.
     * @throws InvalidArgumentException If the configured freshness bound is invalid.
     */
    public function show(
        int $houseId,
        Request $request,
        ResolveThemeView $themes,
        HouseConfiguration $configuration,
        HouseQueries $queries,
        ReadHouseOwnership $ownership,
    ): View {
        abort_unless($configuration->isEnabled(), 404);
        $house = $queries->getCurrentQuery()->findOrFail($houseId);

        $staleAfterSeconds = $configuration->getIntegerConfigValue('stale_after_seconds');

        return $this->renderThemePage($themes, 'houses.show', [
            'house' => $house,
            'presentation' => $queries,
            'owner' => $ownership->getPublicOwner($house),
            'stale' => $house->observed_at->lt(now()->subSeconds($staleAfterSeconds)),
            'backUrl' => $this->backUrl($request, public_route('houses.index')),
        ]);
    }
}
