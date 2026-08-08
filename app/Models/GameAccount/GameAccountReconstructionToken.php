<?php

declare(strict_types=1);

namespace App\Models\GameAccount;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One-time reconstruction link for a pending engine account.
 *
 * Only the SHA-256 digest is stored; the raw token exists just long enough to build the emailed URL.
 *
 * @property int $id
 * @property int $reconstruction_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class GameAccountReconstructionToken extends Model
{
    protected $connection = 'app';

    protected $fillable = [
        'reconstruction_id',
        'token_hash',
        'expires_at',
        'used_at',
        'revoked_at',
    ];

    protected $hidden = ['token_hash'];

    /** @return BelongsTo<GameAccountReconstruction, $this> */
    public function reconstruction(): BelongsTo
    {
        return $this->belongsTo(GameAccountReconstruction::class, 'reconstruction_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
