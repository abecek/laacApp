<?php

declare(strict_types=1);

namespace App\Models\Content;

use App\Domain\Content\PublicPostType;
use Database\Factories\Content\ContentPostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentPost extends Model
{
    /** @use HasFactory<ContentPostFactory> */
    use HasFactory;

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_PUBLISHED = 'published';

    /**
     * Public content is stored in the Laravel app database, never in the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * The attributes that are mass assignable for app-database public content.
     *
     * @var list<string>
     */
    protected $fillable = [
        'category_id',
        'type',
        'status',
        'title',
        'slug',
        'excerpt',
        'body',
        'published_at',
    ];

    /**
     * Get the attributes that should be cast for public read models.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PublicPostType::class,
            'published_at' => 'immutable_datetime',
        ];
    }

    /**
     * Link a post to an optional category without requiring all posts to be categorized.
     *
     * @return BelongsTo<ContentCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ContentCategory::class, 'category_id');
    }

    /**
     * Limit public reads to posts that are explicitly published and already visible.
     *
     * @param  Builder<ContentPost>  $query
     * @return Builder<ContentPost>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_PUBLISHED)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }
}
