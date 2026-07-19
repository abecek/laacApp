<?php

declare(strict_types=1);

namespace App\Models\Content;

use App\Domain\Content\ContentType;
use Database\Factories\Content\ContentCategoryFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Language-independent category aggregate with compatibility accessors for its English translation.
 *
 * @property int $id
 * @property ContentType $type
 * @property string|null $title
 * @property string|null $slug
 * @property string|null $description
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, ContentEntry> $entries
 * @property-read Collection<int, ContentCategoryTranslation> $translations
 */
class ContentCategory extends Model
{
    /** @use HasFactory<ContentCategoryFactory> */
    use HasFactory;

    use SoftDeletes;

    /** @var array<string, mixed> */
    private array $pendingTranslation = [];

    /**
     * Content categories are stored in the Laravel app database, never in the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * The attributes that are mass assignable for app-database content categories.
     *
     * @var list<string>
     */
    protected $fillable = [
        'type',
        'title',
        'slug',
        'description',
        'is_active',
        'sort_order',
    ];

    /**
     * Get the attributes that should be cast for category filtering and display.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ContentType::class,
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Link a category to the public posts that may appear under it.
     *
     * @return HasMany<ContentEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(ContentEntry::class, 'category_id');
    }

    /** @return HasMany<ContentCategoryTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(ContentCategoryTranslation::class);
    }

    protected static function booted(): void
    {
        static::saved(function (ContentCategory $category): void {
            $category->syncPendingTranslation();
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

    public function setDescriptionAttribute(?string $description): void
    {
        $this->pendingTranslation['description'] = $description;
    }

    public function getTitleAttribute(): ?string
    {
        return $this->baseTranslationValue('title');
    }

    public function getSlugAttribute(): ?string
    {
        return $this->baseTranslationValue('slug');
    }

    protected function syncPendingTranslation(): void
    {
        if (! isset($this->pendingTranslation['title'], $this->pendingTranslation['slug'])) {
            return;
        }

        $translation = $this->translations()->firstOrNew(['locale' => 'en']);
        $translation->fill($this->pendingTranslation);
        $translation->save();
        $this->pendingTranslation = [];
        $this->unsetRelation('translations');
    }

    private function baseTranslationValue(string $attribute): ?string
    {
        if (array_key_exists($attribute, $this->pendingTranslation)) {
            return $this->pendingTranslation[$attribute];
        }

        $translation = $this->relationLoaded('translations')
            ? $this->translations->firstWhere('locale', 'en')
            : $this->translations()->where('locale', 'en')->first();
        $value = $translation?->getAttribute($attribute);

        return is_string($value) ? $value : null;
    }
}
