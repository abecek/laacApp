<?php

declare(strict_types=1);

namespace App\Models\Content;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 */
class NavigationMenu extends Model
{
    protected $connection = 'app';

    protected $fillable = ['key', 'name'];

    public function supportsSections(): bool
    {
        return in_array($this->key, ['sidebar', 'right_sidebar'], true);
    }

    /** Serialize edits across the four regions so link moves cannot race section deletion or reordering. */
    public static function lockForEditing(): void
    {
        self::query()->orderBy('id')->lockForUpdate()->get(['id']);
    }

    /** @return HasMany<NavigationItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(NavigationItem::class);
    }

    /** @return HasMany<NavigationSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(NavigationSection::class);
    }
}
