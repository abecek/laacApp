<?php

declare(strict_types=1);

namespace App\Models\Consent;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAgreementPreference extends Model
{
    /**
     * User agreement preferences belong to the Laravel application database, not the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'agreement_id',
        'agreement_version_id',
        'is_accepted',
        'changed_at',
    ];

    /**
     * Link this preference to the public app user who controls it.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Link the preference to the logical agreement for stable key lookups.
     *
     * @return BelongsTo<Agreement, $this>
     */
    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class);
    }

    /**
     * Link the preference to the exact current agreement version it controls.
     *
     * @return BelongsTo<AgreementVersion, $this>
     */
    public function agreementVersion(): BelongsTo
    {
        return $this->belongsTo(AgreementVersion::class);
    }

    /**
     * Cast current preference state and timestamps into stable PHP values.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_accepted' => 'boolean',
            'changed_at' => 'datetime',
        ];
    }
}
