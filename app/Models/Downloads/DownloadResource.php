<?php

declare(strict_types=1);

namespace App\Models\Downloads;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property string|null $pinned_release_id
 */
final class DownloadResource extends Model
{
    protected $connection = 'app';

    protected $fillable = ['key', 'name', 'description'];

    /** @return HasMany<DownloadRelease, $this> */
    public function releases(): HasMany
    {
        return $this->hasMany(DownloadRelease::class);
    }

    /** @return HasMany<DownloadApiToken, $this> */
    public function apiTokens(): HasMany
    {
        return $this->hasMany(DownloadApiToken::class);
    }
}
