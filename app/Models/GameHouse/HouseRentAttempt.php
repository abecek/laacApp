<?php

declare(strict_types=1);

namespace App\Models\GameHouse;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $bill_id
 * @property string $bridge_operation_id
 * @property string $payer_id
 * @property string $payer_name
 * @property string $payer_account_id
 * @property int|null $public_user_id
 * @property string|null $result_code
 * @property string $state
 * @property bool $mail_eligible
 * @property Carbon|null $mail_dispatched_at
 * @property-read HouseRentBill $bill
 * @property-read User|null $publicUser
 */
final class HouseRentAttempt extends Model
{
    protected $connection = 'app';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mail_eligible' => 'boolean',
            'mail_dispatched_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<HouseRentBill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(HouseRentBill::class);
    }

    /** @return BelongsTo<User, $this> */
    public function publicUser(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
