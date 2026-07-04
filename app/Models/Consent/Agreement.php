<?php

declare(strict_types=1);

namespace App\Models\Consent;

use App\Domain\Consent\AgreementRequirement;
use App\Domain\Consent\AgreementStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        'title',
        'requirement',
        'status',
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
