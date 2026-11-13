<?php

declare(strict_types=1);

namespace App\Application\GameGuild;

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
     * Coalesce changed recruitment fields into one public notice; descriptions and avatars stay silent.
     *
     * @param  array<string, mixed>  $before
     *
     * @throws QueryException|JsonEncodingException If the owning transaction cannot persist the notice.
     * @throws Throwable If an outbox model lifecycle listener fails.
     */
    public function settings(GameGuild $guild, string $key, string $actor, array $before): void
    {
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
        if ($changes !== []) {
            $this->record($guild, 'settings:'.$key, 'settings', $actor, details: implode('; ', $changes));
        }
    }

    /**
     * Member proposals become public invitations only after officer approval, once per original request.
     *
     * @throws QueryException|JsonEncodingException If the invitation transaction cannot persist the notice.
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
     * @throws QueryException|JsonEncodingException If lifecycle state and its notice cannot commit together.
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
        GuildActivity::query()->firstOrCreate(['event_key' => $guild->id.':'.$key], [
            'guild_id' => $guild->id, 'lifecycle_operation_id' => $lifecycleId,
            'payload' => ['guild_id' => $guild->external_id,
                'guild_created' => (string) $guild->source_created_at, 'event' => $event,
                'actor' => $actor, 'character' => $character, 'details' => $details,
                'occurred_at' => (string) time()],
        ]);
    }
}
