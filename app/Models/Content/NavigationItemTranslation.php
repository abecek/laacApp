<?php

declare(strict_types=1);

namespace App\Models\Content;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NavigationItemTranslation extends Model
{
    protected $connection = 'app';

    protected $fillable = ['locale', 'label'];

    /** @return BelongsTo<NavigationItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(NavigationItem::class);
    }
}
