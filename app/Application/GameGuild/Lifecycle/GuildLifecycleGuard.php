<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Lifecycle;

use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildLifecycleOperation;
use App\Models\GameGuild\GuildMemberOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use App\Models\GameGuild\GuildWarAgreement;
use Illuminate\Database\QueryException;

final readonly class GuildLifecycleGuard
{
    /**
     * Call under the guild lock before a mutation; scheduled dissolution permits Leave but not other new writes.
     *
     * @throws GuildActionRejectedException If a lifecycle operation owns the guild or source is archived.
     * @throws QueryException If current operation state cannot be read.
     */
    public function mutable(GameGuild $guild, string $action = ''): void
    {
        $this->assertAvailable($guild, $action);
        $operation = GuildLifecycleOperation::query()->where('active_guild_id', $guild->id)->first();
        if ($operation !== null && ! ($action === 'leave' && $operation->action === 'dissolve'
            && $operation->state === 'waiting' && $operation->bridge_operation_id === null)) {
            throw new GuildActionRejectedException('A guild lifecycle operation is in progress.');
        }
    }

    /**
     * Existing commands finish first; lifecycle operations must never invalidate an issued member/admission intent.
     *
     * @throws GuildActionRejectedException If another unresolved business command references this guild.
     * @throws QueryException If business reservations cannot be read.
     */
    public function idle(GameGuild $guild): void
    {
        if (GuildMemberOperation::query()->where('guild_id', $guild->id)->where('state', 'processing')->exists()
            || GuildRecruitmentRequest::query()->where('guild_id', $guild->id)
                ->where('state', 'processing')->exists()) {
            throw new GuildActionRejectedException('A guild operation is already in progress.');
        }
        if (GuildWarAgreement::query()->whereNotNull('bridge_operation_id')
            ->where(fn ($query) => $query->where('guild_one_id', $guild->id)
                ->orWhere('guild_two_id', $guild->id))->exists()) {
            throw new GuildActionRejectedException('A guild operation is already in progress.');
        }
    }

    /** Preserve read-only guild records while allowing the required remediation. */
    private function assertAvailable(GameGuild $guild, string $action): void
    {
        if ($guild->deleted_at !== null || $guild->source_missing_at !== null) {
            throw new GuildActionRejectedException('The guild is unavailable.');
        }
        if ($guild->name_hold_operation_id !== null && $action !== 'rename') {
            throw new GuildActionRejectedException('This guild must change its name before making other changes.');
        }
    }
}
