<?php

declare(strict_types=1);

namespace App\Models\Content;

use App\Domain\Content\ContentStatus;
use App\Domain\Content\ContentType;
use Carbon\CarbonImmutable;
use Database\Factories\Content\ContentEntryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Language-independent CMS entry with compatibility accessors for its base translation.
 *
 * @property int $id
 * @property int|null $category_id
 * @property ContentType $type
 * @property ContentStatus $status
 * @property string|null $system_key
 * @property bool $download_library_enabled
 * @property string $base_locale
 * @property CarbonImmutable|null $published_at
 * @property string|null $title
 * @property string|null $slug
 * @property string|null $excerpt
 * @property string|null $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ContentCategory|null $category
 * @property-read Collection<int, ContentEntryTranslation> $translations
 */
class ContentEntry extends Model
{
    /** @use HasFactory<ContentEntryFactory> */
    use HasFactory;

    use SoftDeletes;

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_SCHEDULED = 'scheduled';

    public const string STATUS_PUBLISHED = 'published';

    /** @var array<string, mixed> */
    private array $pendingTranslation = [];

    protected $connection = 'app';

    protected $fillable = [
        'category_id',
        'type',
        'status',
        'base_locale',
        'published_at',
        'title',
        'slug',
        'excerpt',
        'body',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => ContentType::class,
            'status' => ContentStatus::class,
            'download_library_enabled' => 'boolean',
            'published_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ContentCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ContentCategory::class, 'category_id');
    }

    /** @return HasMany<ContentEntryTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(ContentEntryTranslation::class);
    }

    /**
     * Persist compatibility attributes as the base translation after the aggregate is saved.
     */
    protected static function booted(): void
    {
        static::deleting(function (ContentEntry $entry): void {
            abort_if($entry->system_key !== null, 403);
        });
        static::saved(function (ContentEntry $entry): void {
            $entry->syncPendingTranslation();
        });
    }

    public function setTitleAttribute(string $title): void
    {
        $this->pendingTranslation['title'] = $title;
    }

    public function setSlugAttribute(string $slug): void
    {
        $this->pendingTranslation['slug'] = $slug;
    }

    public function setExcerptAttribute(?string $excerpt): void
    {
        $this->pendingTranslation['excerpt'] = $excerpt;
    }

    public function setBodyAttribute(?string $body): void
    {
        $this->pendingTranslation['body'] = $body;
    }

    public function getTitleAttribute(): ?string
    {
        return $this->baseTranslationValue('title');
    }

    public function getSlugAttribute(): ?string
    {
        return $this->baseTranslationValue('slug');
    }

    public function getExcerptAttribute(): ?string
    {
        return $this->baseTranslationValue('excerpt');
    }

    public function getBodyAttribute(): ?string
    {
        return $this->baseTranslationValue('body');
    }

    /**
     * Limit reads to explicitly published or due scheduled content.
     *
     * @param  Builder<ContentEntry>  $query
     * @return Builder<ContentEntry>
     */
    public function scopeEffectivelyPublished(Builder $query): Builder
    {
        return $query
            ->whereIn('status', [ContentStatus::Published->value, ContentStatus::Scheduled->value])
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    protected function syncPendingTranslation(): void
    {
        if (! isset($this->pendingTranslation['title'], $this->pendingTranslation['slug'])) {
            return;
        }

        $locale = (string) ($this->base_locale ?: 'en');
        $translation = $this->translations()->firstOrNew(['locale' => $locale]);
        $translation->fill([
            ...$this->pendingTranslation,
            'route_scope' => (string) ($this->attributes['type'] ?? ''),
            'body_format' => $translation->exists ? $translation->body_format : 'plain_text',
            'is_indexable' => $translation->exists ? $translation->is_indexable : true,
        ]);
        $translation->save();
        $this->pendingTranslation = [];
        $this->unsetRelation('translations');
    }

    private function baseTranslationValue(string $attribute): ?string
    {
        if (array_key_exists($attribute, $this->pendingTranslation)) {
            return $this->pendingTranslation[$attribute];
        }

        $locale = (string) ($this->base_locale ?: 'en');
        $translation = $this->relationLoaded('translations')
            ? $this->translations->firstWhere('locale', $locale)
            : $this->translations()->where('locale', $locale)->first();

        $value = $translation?->getAttribute($attribute);

        return is_string($value) ? $value : null;
    }
}
