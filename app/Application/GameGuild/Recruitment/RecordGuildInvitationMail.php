<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Recruitment;

use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildInvitationMail;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class RecordGuildInvitationMail
{
    /**
     * Record once in the request transaction, only when an invitation becomes actionable for a linked owner.
     *
     * @throws QueryException If recipient lookup or durable intent persistence fails.
     * @throws Throwable If a mail-intent model lifecycle listener propagates a failure in the owning transaction.
     */
    public function record(GameGuild $guild, GuildRecruitmentRequest $request): void
    {
        if ($request->kind !== 'invitation' || $request->state !== 'pending'
            || $request->target_account_id === null || $request->expires_at === null
            || $request->expires_at->isPast()) {
            return;
        }
        $links = UserGameAccountLink::query()->where($guild->only(['server_key', 'driver_key', 'driver_profile']))
            ->where('external_account_id', $request->target_account_id)->where('status', GameAccountLinkStatus::Active)
            ->limit(2)->get();
        if ($links->count() !== 1) {
            return;
        }
        $link = $links->first();
        $user = User::query()->find($link->user_id);
        if ($user === null || $user->status === PublicUserStatus::Deleted) {
            return;
        }
        GuildInvitationMail::query()->firstOrCreate(['request_id' => $request->id], [
            'user_id' => $user->id, 'link_id' => $link->id, 'recipient_email' => $user->email,
        ]);
    }
}
