<?php

declare(strict_types=1);

namespace App\Models\Content;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Localized category copy stored separately from its language-independent aggregate.
 *
 * @property int $id
 * @property int $content_category_id
 * @property string $locale
 * @property string $title
 * @property string $slug
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ContentCategory $category
 */
class ContentCategoryTranslation extends Model
{
    protected $connection = 'app';

    protected $fillable = ['locale', 'title', 'slug', 'description'];

    /** @return BelongsTo<ContentCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ContentCategory::class, 'content_category_id');
    }
}
