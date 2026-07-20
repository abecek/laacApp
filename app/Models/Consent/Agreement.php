<?php

declare(strict_types=1);

namespace App\Models\Consent;

use App\Domain\Consent\AgreementRequirement;
use App\Domain\Consent\AgreementStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $key
 * @property AgreementRequirement $requirement
 * @property AgreementStatus $status
 * @property string $base_locale
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, AgreementVersion> $versions
 */
class Agreement extends Model
{
    /**
     * Agreements belong to the Laravel application database, not the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'requirement',
        'status',
        'base_locale',
        'sort_order',
    ];

    /**
     * Link all content versions published or drafted for this agreement.
     *
     * @return HasMany<AgreementVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(AgreementVersion::class);
    }

    /**
     * Cast status-like columns into consent enums.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requirement' => AgreementRequirement::class,
            'status' => AgreementStatus::class,
            'sort_order' => 'integer',
        ];
    }
}
