<?php

declare(strict_types=1);

namespace App\Models\Consent;

use App\Domain\Content\ContentBodyFormat;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $agreement_version_id
 * @property string $locale
 * @property string $title
 * @property string $body
 * @property ContentBodyFormat $body_format
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read AgreementVersion $agreementVersion
 */
class AgreementVersionTranslation extends Model
{
    protected $connection = 'app';

    protected $fillable = [
        'agreement_version_id',
        'locale',
        'title',
        'body',
        'body_format',
    ];

    /** Link localized content to its language-independent agreement version. */
    public function agreementVersion(): BelongsTo
    {
        return $this->belongsTo(AgreementVersion::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['body_format' => ContentBodyFormat::class];
    }
}
