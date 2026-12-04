<?php

declare(strict_types=1);

namespace App\Application\Support\Templates;

use App\Application\GameGuild\Access\GuildActorAccess;
use App\Application\GameGuild\GuildQueries;
use App\Application\Support\Contracts\SupportTicketTemplateInterface;
use App\Application\Support\Data\SupportTicketTemplateData;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;

final readonly class GuildLeadershipTicketTemplate implements SupportTicketTemplateInterface
{
    public function __construct(private GuildActorAccess $access, private GuildQueries $guilds) {}

    /**
     * Prefill only for a current member of an attention-marked guild; never trust query-supplied names or IDs.
     *
     * @throws QueryException If membership or scoped guild data cannot be read.
     */
    public function forUser(User $user, string $context): ?SupportTicketTemplateData
    {
        if (! preg_match('/^[1-9][0-9]{0,17}$/D', $context)) {
            return null;
        }
        $guild = $this->guilds->guilds()->where('leadership_attention', true)->find($context);
        if ($guild === null) {
            return null;
        }
        try {
            if ($this->access->role($user, $guild) === 'outsider') {
                return null;
            }
        } catch (AuthorizationException) {
            return null;
        }

        return new SupportTicketTemplateData(subject: 'Guild leadership assistance: '.$guild->name,
            message: "Hello Support,\n\nOur guild needs help restoring active leadership.\n\n"
                .'Guild name: '.$guild->name."\nLAAC guild ID: ".$guild->id
                ."\nGame guild ID: ".$guild->external_id."\nLAAC public user ID: ".$user->id
                ."\n\nPlease review the available successor candidates.\n\nThank you.",
            category: SupportTicketCategoryKey::AccountAccess);
    }
}
