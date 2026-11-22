<?php

declare(strict_types=1);

namespace App\Models\GameHouse;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $auction_id
 * @property int $listing_revision
 * @property int $admin_user_id
 * @property string $house_name
 * @property string $guild_name
 * @property Carbon|null $sent_at
 * @property Carbon|null $discarded_at
 */
final class GuildHouseSaleApprovalMail extends Model
{
    protected $connection = 'app';

    protected $table = 'guild_house_sale_approval_mail';

    protected $guarded = [];

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'discarded_at' => 'datetime'];
    }
}
