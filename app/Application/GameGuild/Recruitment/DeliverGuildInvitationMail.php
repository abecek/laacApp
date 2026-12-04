<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Application\GameGuild\Notifications\GuildInvitationNotification;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildInvitationMail;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use PDOException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class DeliverGuildInvitationMail
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * Serialize delivery and discard obsolete or reassigned invitations rather than disclose them to another owner.
     *
     * @throws QueryException|PDOException If delivery metadata or transaction lifecycle persistence fails.
     * @throws TransportExceptionInterface If SMTP delivery cannot be confirmed; queue retries retain the intent.
     * @throws Throwable If notification/model/transaction extensions propagate another failure.
     */
    public function deliver(int $eventId): void
    {
        $this->database->connection('app')->transaction(function () use ($eventId): void {
            $mail = GuildInvitationMail::query()->whereKey($eventId)->lockForUpdate()->first();
            if ($mail === null || $mail->sent_at !== null || $mail->discarded_at !== null) {
                return;
            }
            $request = GuildRecruitmentRequest::query()->whereKey($mail->request_id)->lockForUpdate()->first();
            $guild = GameGuild::query()->find($request?->guild_id);
            if (! $this->isActionable($request, $guild)) {
                $mail->update(['discarded_at' => now()]);

                return;
            }
            assert($request instanceof GuildRecruitmentRequest && $guild instanceof GameGuild);
            $scope = $guild->only(['server_key', 'driver_key', 'driver_profile']);
            $user = User::query()->whereKey($mail->user_id)->lockForUpdate()->first();
            $link = UserGameAccountLink::query()->where($scope)->whereKey($mail->link_id)->lockForUpdate()->first();
            $character = GameCharacter::query()->where($scope)->where('external_character_id', $request->character_id)
                ->whereNull('source_missing_at')->lockForUpdate()->first();
            if (! $this->isRecipientCurrent($mail, $user)
                || ! $this->isCurrentOwner($mail, $request, $link, $character)) {
                $mail->update(['discarded_at' => now()]);

                return;
            }
            assert($user instanceof User && $character instanceof GameCharacter);
            $user->notify(new GuildInvitationNotification($request, $guild->name, $character->name));
            $mail->update(['sent_at' => now()]);
        }, 3);
    }

    /** Suppress mail for requests that can no longer be reviewed as active invitations. */
    private function isActionable(?GuildRecruitmentRequest $request, ?GameGuild $guild): bool
    {
        return $request !== null && $guild !== null && $guild->deleted_at === null
            && $guild->source_missing_at === null && $guild->recruitment_mode !== 'closed'
            && $request->kind === 'invitation' && $request->state === 'pending'
            && $request->expires_at !== null && $request->expires_at->isFuture();
    }

    /** An address change invalidates the original private recipient snapshot rather than redirecting the mail. */
    private function isRecipientCurrent(GuildInvitationMail $mail, ?User $user): bool
    {
        return $user !== null && $user->status !== PublicUserStatus::Deleted && $user->email === $mail->recipient_email;
    }

    /** Require the original active link and current scoped character ownership at the time of delivery. */
    private function isCurrentOwner(
        GuildInvitationMail $mail,
        ?GuildRecruitmentRequest $request,
        ?UserGameAccountLink $link,
        ?GameCharacter $character,
    ): bool {
        return $request !== null && $link !== null && $link->status === GameAccountLinkStatus::Active
            && $link->user_id === $mail->user_id && $link->external_account_id === $request->target_account_id
            && $character !== null && $character->external_account_id === $link->external_account_id
            && ! $character->deletion_pending;
    }
}
