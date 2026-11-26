<?php

declare(strict_types=1);

namespace App\Models\Content;

use App\Domain\Content\ContentBodyFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Localized public document and its per-locale routing and indexing metadata.
 *
 * @property int $id
 * @property int $content_entry_id
 * @property int|null $download_library_position
 * @property string $locale
 * @property string $route_scope
 * @property string $title
 * @property string $slug
 * @property string|null $excerpt
 * @property string|null $body
 * @property ContentBodyFormat $body_format
 * @property string|null $seo_title
 * @property string|null $meta_description
 * @property bool $is_indexable
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ContentEntry $entry
 */
class ContentEntryTranslation extends Model
{
    protected $connection = 'app';

    protected $fillable = [
        'locale',
        'route_scope',
        'title',
        'slug',
        'excerpt',
        'body',
        'body_format',
        'seo_title',
        'meta_description',
        'is_indexable',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'body_format' => ContentBodyFormat::class,
            'is_indexable' => 'boolean',
            'download_library_position' => 'integer',
        ];
    }

    /** @return BelongsTo<ContentEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(ContentEntry::class, 'content_entry_id');
    }
}
