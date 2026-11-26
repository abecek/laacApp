<?php

declare(strict_types=1);

namespace App\Models\Content;

use App\Domain\Content\NavigationAudience;
use App\Domain\Content\NavigationLinkType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An ordered navigation target with localized labels.
 *
 * @property int $id
 * @property string $key
 * @property int $navigation_menu_id
 * @property int|null $navigation_section_id
 * @property int|null $parent_id
 * @property NavigationLinkType $link_type
 * @property int|null $content_entry_id
 * @property string|null $route_name
 * @property string|null $external_url
 * @property NavigationAudience $audience
 * @property bool $open_in_new_tab
 * @property bool $is_active
 * @property bool $is_default
 * @property int $sort_order
 * @property-read NavigationMenu $menu
 * @property-read NavigationSection|null $section
 * @property-read ContentEntry|null $page
 * @property-read Collection<int, NavigationItemTranslation> $translations
 */
class NavigationItem extends Model
{
    protected $connection = 'app';

    protected $fillable = [
        'key',
        'navigation_menu_id',
        'navigation_section_id',
        'parent_id',
        'link_type',
        'content_entry_id',
        'route_name',
        'external_url',
        'audience',
        'open_in_new_tab',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'link_type' => NavigationLinkType::class,
            'audience' => NavigationAudience::class,
            'open_in_new_tab' => 'boolean',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    /** @return BelongsTo<NavigationMenu, $this> */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(NavigationMenu::class, 'navigation_menu_id');
    }

    /** @return BelongsTo<NavigationSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(NavigationSection::class, 'navigation_section_id');
    }

    /** @return BelongsTo<ContentEntry, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(ContentEntry::class, 'content_entry_id');
    }

    /** @return HasMany<NavigationItemTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(NavigationItemTranslation::class);
    }
}
