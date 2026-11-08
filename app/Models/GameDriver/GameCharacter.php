<?php

declare(strict_types=1);

namespace App\Models\GameDriver;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Published, engine-owned character data for portal reads.
 *
 * Ownership is intentionally unresolved here: an external account may be linked, awaiting reconstruction,
 * excluded, conflicting, or not imported into LAAC at all.
 *
 * @property int $id
 * @property string $server_key
 * @property string $driver_key
 * @property string $driver_profile
 * @property string $external_character_id
 * @property string $external_account_id
 * @property string $name
 * @property string $name_normalized
 * @property int $level
 * @property string $experience
 * @property string $vocation_key
 * @property string|null $vocation_name
 * @property string|null $vocation_group_key
 * @property string|null $vocation_group_name
 * @property string $sex_key
 * @property bool $visible
 * @property bool $privileged
 * @property Carbon|null $last_login_at
 * @property Carbon|null $last_logout_at
 * @property Carbon|null $source_missing_at
 * @property int|null $last_sync_run_id
 * @property bool $deletion_pending
 * @property-read int|null $public_user_id Owner ID selected by the admin listing query.
 * @property-read string|null $public_user_nickname Owner nickname selected by the admin listing query.
 * @property-read GameCharacterDeletion|null $deletionRequest
 */
class GameCharacter extends Model
{
    protected $connection = 'app';

    protected $fillable = [
        'server_key',
        'driver_key',
        'driver_profile',
        'external_character_id',
        'external_account_id',
        'name',
        'name_normalized',
        'level',
        'experience',
        'vocation_key',
        'vocation_name',
        'vocation_group_key',
        'vocation_group_name',
        'sex_key',
        'visible',
        'privileged',
        'last_login_at',
        'last_logout_at',
        'source_missing_at',
        'last_sync_run_id',
    ];

    /** Limit reads by source state only; account ownership and privilege remain separate policies. */
    public function scopeSourceAvailable(Builder $query): Builder
    {
        return $query->whereNull('source_missing_at')->where('visible', true);
    }

    /**
     * Latest request remains visible in admin after cancellation; hard deletion retains its separate tombstone.
     *
     * @return HasOne<GameCharacterDeletion, $this>
     */
    public function deletionRequest(): HasOne
    {
        return $this->hasOne(GameCharacterDeletion::class, 'character_id')->latestOfMany();
    }

    /** @return HasMany<CharacterProfileImage, $this> */
    public function profileImages(): HasMany
    {
        return $this->hasMany(CharacterProfileImage::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'experience' => 'decimal:0',
            'visible' => 'boolean',
            'public_visible' => 'boolean',
            'deletion_pending' => 'boolean',
            'privileged' => 'boolean',
            'last_login_at' => 'datetime',
            'last_logout_at' => 'datetime',
            'source_missing_at' => 'datetime',
            'last_sync_run_id' => 'integer',
        ];
    }
}
