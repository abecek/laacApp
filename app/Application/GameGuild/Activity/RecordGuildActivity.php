<?php

declare(strict_types=1);

namespace App\Application\GameGuild\Activity;

use App\Models\GameDriver\GameCharacter;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildActivity;
use App\Models\GameGuild\GuildLifecycleOperation;
use App\Models\GameGuild\GuildRecruitmentRequest;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\QueryException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class RecordGuildActivity
{
    /**
     * Record a guild house sale announcement or cancellation.
     *
     * @throws QueryException If the outbox entry cannot be read or persisted.
     * @throws JsonEncodingException If the outbox payload cannot be encoded.
     * @throws Throwable If a guild activity model lifecycle listener fails.
     */
    public function houseSale(GameGuild $guild, int $auctionId, string $houseName, string $event): void
    {
        $this->record($guild, $event.':'.$auctionId, $event, 'Guild leader', mb_substr($houseName, 0, 255));
    }

    /**
     * Record each entry into administrative review, independently of payment-attempt warnings.
     *
     * @throws QueryException If the outbox entry cannot be read or persisted.
     * @throws JsonEncodingException If the outbox payload cannot be encoded.
     * @throws Throwable If a guild activity model lifecycle listener fails.
     */
    public function houseRentReview(GameGuild $guild, int $billId, int $protectedUntil, string $houseName): void
    {
        $this->record($guild, 'house-rent-review:'.$billId.':'.$protectedUntil, 'house_rent_review',
            'System', mb_substr($houseName, 0, 255));
    }

    /**
     * Publish a channel notice for the administrative hold without disclosing its reason.
     *
     * @throws QueryException If the outbox entry cannot be read or persisted.
     * @throws JsonEncodingException If the outbox payload cannot be encoded.
     * @throws Throwable If a guild activity model lifecycle listener fails.
     */
    public function nameChangeRequired(GameGuild $guild, int $operationId): void
    {
        $this->record($guild, 'name-change-required:'.$operationId, 'name_change_required', 'Administration');
    }

    /**
     * Preserve the old and new names in the confirmed rename event.
     *
     * @throws QueryException If the outbox entry cannot be read or persisted.
     * @throws JsonEncodingException If the outbox payload cannot be encoded.
     * @throws Throwable If a guild activity model lifecycle listener fails.
     */
    public function renamed(GameGuild $guild, string $commandId, string $previousName, string $name): void
    {
        $this->record($guild, 'renamed:'.$commandId, 'guild_renamed', 'Guild leader', $previousName, $name);
    }

    /**
     * Coalesce changed recruitment fields into one public notice; descriptions and avatars stay silent.
     *
     * @param  array<string, mixed>  $before
     *
     * @throws QueryException|JsonEncodingException If the owning transaction cannot persist the notice.
     * @throws Throwable If an outbox model lifecycle listener fails.
     */
    public function settings(GameGuild $guild, string $key, string $actor, array $before): void
    {
        // The owning settings transaction already holds the guild row; publisher takes the same lock first.
        $pending = GuildActivity::query()->where('guild_id', $guild->id)->whereNull('bridge_operation_id')
            ->whereNull('finished_at')->whereNotNull('settings_before')->orderByDesc('id')->lockForUpdate()->first();
        $fields = ['recruitment_mode', 'inviter_role', 'minimum_level', 'premium_required'];
        $oldSettings = array_intersect_key($before, array_flip($fields));
        if (! $this->canCoalesce($pending, $actor, $oldSettings)) {
            $pending = null;
        }
        $before = $pending->settings_before ?? $before;
        $labels = ['recruitment_mode' => 'Recruitment', 'inviter_role' => 'Who may send invitations',
            'minimum_level' => 'Minimum joining level', 'premium_required' => 'Premium required to join'];
        $changes = [];
        foreach ($labels as $field => $label) {
            $old = $this->setting($field, $before[$field]);
            $new = $this->setting($field, $guild->getAttribute($field));
            if ($old !== $new) {
                $changes[] = $label.': '.$old.' -> '.$new;
            }
        }
        if ($pending !== null) {
            $pending->update(['payload' => [...$pending->payload, 'details' => implode('; ', $changes)],
                'settings_after' => $guild->only($fields),
                'finished_at' => $changes === [] ? now() : null,
                'result_code' => $changes === [] ? 'coalesced_noop' : null]);
        } elseif ($changes !== []) {
            $this->record($guild, 'settings:'.$key, 'settings', $actor, details: implode('; ', $changes));
            GuildActivity::query()->where('event_key', $guild->id.':settings:'.$key)
                ->update(['settings_before' => $before, 'settings_after' => $guild->only($fields)]);
        }
    }

    /**
     * Member proposals become public invitations only after officer approval, once per original request.
     *
     * @throws QueryException If the character name or outbox entry cannot be read or persisted.
     * @throws JsonEncodingException If the outbox payload cannot be encoded.
     * @throws Throwable If an outbox model lifecycle listener fails.
     */
    public function invitation(GameGuild $guild, GuildRecruitmentRequest $request): void
    {
        if ($request->kind !== 'invitation' || $request->state !== 'pending') {
            return;
        }
        $scope = $guild->only(['server_key', 'driver_key', 'driver_profile']);
        $name = GameCharacter::query()->where($scope)->where('external_character_id', $request->character_id)
            ->value('name');
        if (is_string($name)) {
            $this->record($guild, 'invitation:'.$request->id, 'invitation',
                $request->invited_by_character_name ?? 'System', $name);
        }
    }

    /**
     * Distinct identities separate waiting, attention, scheduling and cancellation; never include ban reasons.
     *
     * @throws QueryException If the leader name or outbox entry cannot be read or persisted.
     * @throws JsonEncodingException If the outbox payload cannot be encoded.
     * @throws Throwable If an outbox model lifecycle listener fails.
     */
    public function lifecycle(GameGuild $guild, GuildLifecycleOperation $operation, string $transition): void
    {
        $event = match (true) {
            $operation->action === 'dissolve' && $transition === 'requested' => 'dissolution_scheduled',
            $operation->action === 'dissolve' && $transition === 'cancelled' => 'dissolution_cancelled',
            $operation->mode === 'system' && $transition === 'requested' => 'succession_pending',
            $operation->mode === 'system' && $transition === 'attention' => 'succession_attention',
            default => null,
        };
        if ($event === null) {
            return;
        }
        $scope = $guild->only(['server_key', 'driver_key', 'driver_profile']);
        $owner = GameCharacter::query()->where($scope)->where('external_character_id', $guild->leader_id)
            ->value('name');
        $actor = $operation->admin_id !== null ? 'Administration'
            : ($operation->mode === 'system' ? 'System' : (is_string($owner) ? $owner : 'Guild leader'));
        $this->record($guild, 'lifecycle:'.$operation->id.':'.$event, $event, $actor,
            details: $operation->due_at?->utc()->format('Y-m-d H:i').' UTC', lifecycleId: $operation->id);
    }

    /** @param array<string, mixed> $before Only an uninterrupted same-author settings chain can merge. */
    private function canCoalesce(?GuildActivity $pending, string $actor, array $before): bool
    {
        return $pending !== null && $pending->payload['actor'] === $actor && $pending->settings_after === $before;
    }

    /** Render only bounded, known recruitment values, not an arbitrary user-supplied message. */
    private function setting(string $field, mixed $value): string
    {
        if ($field === 'premium_required') {
            return filter_var($value, FILTER_VALIDATE_BOOL) ? 'Yes' : 'No';
        }

        return match ((string) $value) {
            'invitation_only' => 'Invitation only', 'open' => 'Open', 'closed' => 'Closed',
            'leader' => 'Leader', 'vice_leader' => 'Leader and vice-leaders', 'member' => 'All members',
            default => (string) $value,
        };
    }

    /**
     * Caller owns the transaction: no remote access or dispatch may escape a rolled-back business write.
     *
     * @throws QueryException|JsonEncodingException If durable notice persistence fails.
     * @throws Throwable If an outbox model lifecycle listener fails.
     */
    private function record(GameGuild $guild, string $key, string $event, string $actor,
        string $character = '', string $details = '', ?int $lifecycleId = null): void
    {
        if (GuildActivity::query()->where('event_key', $guild->id.':'.$key)->exists()) {
            return;
        }
        $cap = max(1, (int) config('game-guilds.notification_backlog', 100));
        $old = GuildActivity::query()->where('guild_id', $guild->id)->whereNull('finished_at')
            ->whereNull('bridge_operation_id')->orderByDesc('id')->skip($cap - 1)->take(100)->pluck('id');
        GuildActivity::query()->whereIn('id', $old)->update(['finished_at' => now(), 'result_code' => 'backlog_limit']);
        GuildActivity::query()->firstOrCreate(['event_key' => $guild->id.':'.$key], [
            'guild_id' => $guild->id, 'lifecycle_operation_id' => $lifecycleId,
            'payload' => ['guild_id' => $guild->external_id,
                'guild_created' => (string) $guild->source_created_at, 'event' => $event,
                'actor' => $actor, 'character' => $character, 'details' => $details,
                'occurred_at' => (string) time()],
        ]);
    }
}
