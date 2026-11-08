<?php

declare(strict_types=1);

namespace App\Application\Support\Templates;

use App\Application\Support\Contracts\SupportTicketTemplateInterface;
use App\Application\Support\Data\SupportTicketTemplateData;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Models\GameDriver\GameCharacterDeletion;
use App\Models\User;
use Illuminate\Database\QueryException;

final class CharacterDeletionTicketTemplate implements SupportTicketTemplateInterface
{
    /**
     * Prefill only the owner's ongoing deletion; query parameters never supply trusted names or ticket content.
     *
     * @throws QueryException If the deletion journal cannot be read.
     */
    public function forUser(User $user, string $context): ?SupportTicketTemplateData
    {
        if (! preg_match('/^[1-9][0-9]{0,17}$/D', $context)) {
            return null;
        }

        $deletion = GameCharacterDeletion::query()->where('user_id', $user->getKey())
            ->where('active_character_id', $context)
            ->whereIn('state', ['marking', 'pending', 'cancelling', 'purging'])->first();

        if ($deletion === null) {
            return null;
        }

        return new SupportTicketTemplateData(
            subject: 'Character deletion assistance: '.$deletion->character_name,
            message: "Hello Support,\n\nI need help with the scheduled deletion of my character.\n\n"
                .'Character name: '.$deletion->character_name."\n"
                .'LAAC public user ID: '.$user->getKey()."\n"
                .'LAAC character ID: '.$context."\n"
                .'Game character ID: '.$deletion->external_character_id."\n"
                .'Deletion request ID: '.$deletion->getKey()."\n"
                .'Scheduled deletion: '.$deletion->due_at->format('Y-m-d H:i')." UTC\n\n"
                ."Please cancel the deletion if it is still possible.\n\nThank you.",
            category: SupportTicketCategoryKey::AccountAccess,
        );
    }
}
