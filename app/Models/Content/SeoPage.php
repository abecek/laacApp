<?php

declare(strict_types=1);

namespace App\Models\Content;

use App\Domain\Content\SeoPageSource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Stable SEO registry record for a public system route or manually registered path.
 *
 * @property int $id
 * @property string $key
 * @property SeoPageSource $source
 * @property string|null $route_name
 * @property string|null $path
 * @property bool $is_active
 * @property bool $is_indexable
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, SeoPageTranslation> $translations
 */
class SeoPage extends Model
{
    protected $connection = 'app';

    protected $fillable = ['key', 'source', 'route_name', 'path', 'is_active', 'is_indexable'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'source' => SeoPageSource::class,
            'is_active' => 'boolean',
            'is_indexable' => 'boolean',
        ];
    }

    /** @return HasMany<SeoPageTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(SeoPageTranslation::class);
    }
}
