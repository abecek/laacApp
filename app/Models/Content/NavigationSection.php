<?php

declare(strict_types=1);

namespace App\Models\Content;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $navigation_menu_id
 * @property array<string, string> $labels
 * @property int $sort_order
 * @property bool $is_active
 * @property-read NavigationMenu $menu
 */
final class NavigationSection extends Model
{
    protected $connection = 'app';

    protected $fillable = ['navigation_menu_id', 'labels', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['labels' => 'array', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<NavigationMenu, $this> */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(NavigationMenu::class, 'navigation_menu_id');
    }

    /** @return HasMany<NavigationItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(NavigationItem::class);
    }
}
