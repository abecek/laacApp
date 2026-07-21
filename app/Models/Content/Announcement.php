<?php

declare(strict_types=1);

namespace App\Models\Content;

use App\Domain\Content\AnnouncementTone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A time-boxed global public announcement with localized copy.
 *
 * @property int $id
 * @property AnnouncementTone $tone
 * @property string|null $external_url
 * @property bool $is_dismissible
 * @property bool $is_active
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property-read Collection<int, AnnouncementTranslation> $translations
 */
class Announcement extends Model
{
    protected $connection = 'app';

    protected $fillable = ['tone', 'external_url', 'is_dismissible', 'is_active', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return [
            'tone' => AnnouncementTone::class,
            'is_dismissible' => 'boolean',
            'is_active' => 'boolean',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<AnnouncementTranslation, $this> */
    public function translations(): HasMany
    {
        return $this->hasMany(AnnouncementTranslation::class);
    }

    /**
     * @param  Builder<Announcement>  $query
     * @return Builder<Announcement>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where(fn (Builder $window): Builder => $window
                ->whereNull('starts_at')
                ->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $window): Builder => $window
                ->whereNull('ends_at')
                ->orWhere('ends_at', '>', now()));
    }
}
