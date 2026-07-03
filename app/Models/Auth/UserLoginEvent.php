<?php

declare(strict_types=1);

namespace App\Models\Auth;

use App\Models\User;
use Database\Factories\Auth\UserLoginEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Public user login audit record stored independently from the game database.
 */
class UserLoginEvent extends Model
{
    /** @use HasFactory<UserLoginEventFactory> */
    use HasFactory;

    protected $connection = 'app';

    protected $table = 'users_login_events';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'ip_address',
        'user_agent',
        'logged_in_at',
    ];

    /**
     * Link this audit record to the public application identity that logged in.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Preserve login timestamps as immutable audit dates in application code.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'logged_in_at' => 'datetime',
        ];
    }
}
