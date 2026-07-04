<?php

declare(strict_types=1);

namespace App\Models\Consent;

use App\Domain\Consent\AgreementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AgreementVersion extends Model
{
    /**
     * Agreement versions belong to the Laravel application database, not the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'agreement_id',
        'version',
        'title',
        'body',
        'status',
        'published_at',
    ];

    /**
     * Link this content version back to the logical agreement it belongs to.
     *
     * @return BelongsTo<Agreement, $this>
     */
    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class);
    }

    /**
     * Link user acceptances recorded for this exact agreement version.
     *
     * @return HasMany<UserAgreementAcceptance, $this>
     */
    public function acceptances(): HasMany
    {
        return $this->hasMany(UserAgreementAcceptance::class);
    }

    /**
     * Cast publication metadata and status into stable PHP types.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AgreementStatus::class,
            'published_at' => 'datetime',
        ];
    }
}
