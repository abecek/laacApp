<?php

declare(strict_types=1);

namespace App\Application\GameAccount;

use App\Application\Admin\RecordAdminUserActivity;
use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\Notifications\GameAccountReconstructionLinkNotification;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\GameAccount\GameAccountReconstructionStatus;
use App\Models\AdminUser;
use App\Models\GameAccount\GameAccountReconstruction;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Reissue one reconstruction link on operator request.
 *
 * This is the only recovery path when a link expired, was never delivered, or must be replaced because
 * the previous one may have been intercepted. Issuing revokes the previous link, so exactly one remains
 * usable.
 */
final readonly class ResendGameAccountReconstructionLink
{
    public function __construct(
        private IssueGameAccountReconstructionLink $links,
        private RecordAdminUserActivity $activity,
    ) {}

    /**
     * @throws GameAccountOperationException when the record cannot be contacted or is terminal
     * @throws Throwable when issuing the link fails
     */
    public function resend(AdminUser $actor, GameAccountReconstruction $record): void
    {
        $created = $this->links->issue($record, [
            GameAccountReconstructionStatus::LinkSent,
            GameAccountReconstructionStatus::Expired,
        ]);

        Notification::route('mail', (string) $record->email)->notify(
            new GameAccountReconstructionLinkNotification(
                $record->account_name,
                $created->rawToken,
                $created->expiresAt,
            ),
        );

        $this->activity->record(
            $actor,
            AdminUserActivityType::GameAccountReconstructionLinkResent,
            'game_account_reconstruction',
            $record->getKey(),
            [
                'game_account_reconstruction_id' => $record->getKey(),
                'external_account_id' => $record->external_account_id,
                'link_send_count' => $record->link_send_count,
            ],
        );
    }
}
