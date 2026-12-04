<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public\GameGuild;

use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\GuildConfiguration;
use App\Application\GameGuild\GuildQueries;
use App\Application\GameGuild\War\GuildWarQueries;
use App\Application\Theme\ResolveThemeView;
use App\Http\Controllers\Public\Abstracts\PublicThemeController;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class PublicGuildController extends PublicThemeController
{
    /** Render the catalog shell; queries and pagination belong to its Livewire component. */
    public function index(ResolveThemeView $themes, GuildConfiguration $configuration): View
    {
        abort_unless($configuration->enabled(), 404);

        return $this->renderThemePage($themes, 'guilds.index');
    }

    /** Resolve only a current, source-compatible public guild identifier. */
    public function show(int $guildId, Request $request, ResolveThemeView $themes, GuildConfiguration $configuration,
        GuildQueries $queries): View
    {
        abort_unless($configuration->enabled(), 404);
        $guild = $queries->guilds()->findOrFail($guildId);

        return $this->renderThemePage($themes, 'guilds.show', ['guild' => $guild,
            'backUrl' => $this->backUrl($request, public_route('guilds.index'))]);
    }

    /** Gate form access before rendering while the application use case rechecks every submitted mutation. */
    public function create(Request $request, ResolveThemeView $themes, GuildConfiguration $configuration,
        GuildActorAccess $access): View
    {
        abort_unless($configuration->enabled('creation_enabled'), 404);
        $actor = $request->user();
        assert($actor instanceof User);
        $access->user($actor);

        return $this->renderThemePage($themes, 'guilds.create');
    }

    /** Private management performs fresh source authorization inside the Livewire boundary. */
    public function manage(int $guildId, ResolveThemeView $themes, GuildConfiguration $configuration,
        GuildQueries $queries): View
    {
        abort_unless($configuration->enabled() && $configuration->enabled('management_enabled'), 404);

        return $this->renderThemePage($themes, 'guilds.manage', ['guild' => $queries->guilds()->findOrFail($guildId)]);
    }

    /** Keep private recruitment separate from leader-only presentation settings. */
    public function recruitment(int $guildId, ResolveThemeView $themes, GuildConfiguration $configuration,
        GuildQueries $queries): View
    {
        abort_unless($configuration->enabled() && $configuration->enabled('management_enabled'), 404);

        return $this->renderThemePage($themes, 'guilds.recruitment',
            ['guild' => $queries->guilds()->findOrFail($guildId)]);
    }

    /** Private member controls recheck source authority inside the Livewire boundary before disclosing a roster. */
    public function members(int $guildId, ResolveThemeView $themes, GuildConfiguration $configuration,
        GuildQueries $queries): View
    {
        abort_unless($configuration->enabled() && $configuration->enabled('management_enabled'), 404);

        return $this->renderThemePage($themes, 'guilds.members', ['guild' => $queries->guilds()->findOrFail($guildId)]);
    }

    /** War views remain independently switchable without disabling their scheduled source reads. */
    public function wars(ResolveThemeView $themes, GuildConfiguration $configuration): View
    {
        abort_unless($configuration->enabled() && $configuration->enabled('wars_enabled'), 404);

        return $this->renderThemePage($themes, 'guilds.wars');
    }

    /** A war can retain historical names even when either participating guild has disappeared. */
    public function war(int $warId, Request $request, ResolveThemeView $themes, GuildConfiguration $configuration,
        GuildWarQueries $queries): View
    {
        abort_unless($configuration->enabled() && $configuration->enabled('wars_enabled'), 404);

        return $this->renderThemePage($themes, 'guilds.war', ['war' => $queries->wars()->findOrFail($warId),
            'backUrl' => $this->backUrl($request, public_route('guilds.wars'))]);
    }
}
