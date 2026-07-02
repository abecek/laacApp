<?php

declare(strict_types=1);

namespace App\Models\Content;

use App\Domain\Content\PublicPostType;
use Database\Factories\Content\ContentCategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentCategory extends Model
{
    /** @use HasFactory<ContentCategoryFactory> */
    use HasFactory;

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
            'type' => PublicPostType::class,
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Link a category to the public posts that may appear under it.
     *
     * @return HasMany<ContentPost, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(ContentPost::class, 'category_id');
    }
}
