<?php

declare(strict_types=1);

namespace App\Models\Consent;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAgreementAcceptance extends Model
{
    /**
     * User agreement acceptances belong to the Laravel application database, not the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'agreement_id',
        'agreement_version_id',
        'accepted_at',
        'presented_locale',
        'ip_address',
        'user_agent',
    ];

    /**
     * Link the acceptance to the public app user who accepted the agreement.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Link the acceptance to the logical agreement for lookup by agreement key.
     *
     * @return BelongsTo<Agreement, $this>
     */
    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class);
    }

    /**
     * Link the acceptance to the exact agreement text/version accepted by the user.
     *
     * @return BelongsTo<AgreementVersion, $this>
     */
    public function agreementVersion(): BelongsTo
    {
        return $this->belongsTo(AgreementVersion::class);
    }

    /**
     * Cast acceptance timestamps into Carbon instances for audit use.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
        ];
    }
}
