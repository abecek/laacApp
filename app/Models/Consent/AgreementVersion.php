<?php

declare(strict_types=1);

namespace App\Models\Consent;

use App\Domain\Consent\AgreementStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $agreement_id
 * @property string $version
 * @property AgreementStatus $status
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Agreement $agreement
 * @property-read Collection<int, AgreementVersionTranslation> $translations
 */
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

    /** @return HasMany<AgreementVersionTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(AgreementVersionTranslation::class);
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
