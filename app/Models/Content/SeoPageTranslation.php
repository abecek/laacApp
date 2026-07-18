<?php

declare(strict_types=1);

namespace App\Models\Content;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Per-locale search metadata for a stable SEO registry page.
 *
 * @property int $id
 * @property int $seo_page_id
 * @property string $locale
 * @property string|null $seo_title
 * @property string|null $meta_description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SeoPage $page
 */
class SeoPageTranslation extends Model
{
    protected $connection = 'app';

    protected $fillable = ['locale', 'seo_title', 'meta_description'];

    /** @return BelongsTo<SeoPage, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(SeoPage::class, 'seo_page_id');
    }
}
