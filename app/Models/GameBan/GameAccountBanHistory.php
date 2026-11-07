<?php

declare(strict_types=1);

namespace App\Models\GameBan;

use Illuminate\Database\Eloquent\Model;

final class GameAccountBanHistory extends Model
{
    protected $connection = 'app';

    protected $table = 'game_account_ban_history';

    protected $guarded = [];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'operation_id' => 'integer', 'banned_at' => 'integer', 'ended_at' => 'integer'];
    }
}
