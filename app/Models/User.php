<?php

declare(strict_types=1);

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Domain\Auth\PublicUserStatus;
use App\Models\Auth\UserEmailChangeHistory;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Auth\UserEmailVerificationToken;
use App\Models\Auth\UserLoginEvent;
use App\Models\Auth\UserPasswordChangeToken;
use App\Models\Auth\UserPasswordResetToken;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\Auth\UserTwoFactorResetRequest;
use App\Models\Consent\UserAgreementAcceptance;
use App\Models\Consent\UserAgreementPreference;
use App\Models\GameAccount\GameAccountOperation;
use App\Models\GameAccount\UserGameAccountLink;
use App\Models\GameBan\GameAccountBanControl;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\GameDriver\GameCharacter;
use App\Models\ItemShop\ShopOrder;
use App\Models\ItemShop\ShopPointPayment;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use App\Models\Support\SupportTicketMessage;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * Public application identity mapped separately from the TFS game account.
 *
 * @property int $id
 * @property string $nickname
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property int $auth_session_version
 * @property PublicUserStatus $status
 * @property string|null $country_code
 * @property string|null $gender
 * @property string|null $phone_country_code
 * @property string|null $phone_number
 * @property string|null $phone_e164
 * @property Carbon|null $two_factor_enabled_at
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes
 * @property int|null $two_factor_last_verified_timestep
 * @property string|null $recovery_key_hash
 * @property string|null $recovery_key_lookup_key_id
 * @property string|null $recovery_key_lookup_digest
 * @property Carbon|null $recovery_key_generated_at
 * @property Carbon|null $recovery_key_last_used_at
 * @property Carbon|null $recovery_key_revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Public users are stored in the Laravel app database, not the TFS/game database.
     */
    protected $connection = 'app';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nickname',
        'email',
        'password',
        'status',
        'country_code',
        'gender',
        'phone_country_code',
        'phone_number',
        'phone_e164',
        'two_factor_enabled_at',
        'two_factor_confirmed_at',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_last_verified_timestep',
        'recovery_key_hash',
        'recovery_key_lookup_key_id',
        'recovery_key_lookup_digest',
        'recovery_key_generated_at',
        'recovery_key_last_used_at',
        'recovery_key_revoked_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'recovery_key_hash',
        'recovery_key_lookup_key_id',
        'recovery_key_lookup_digest',
    ];

    /**
     * Link future public-login audit records to this application user.
     *
     * @return HasMany<UserLoginEvent, $this>
     */
    public function loginEvents(): HasMany
    {
        return $this->hasMany(UserLoginEvent::class);
    }

    /**
     * Match source ownership by account and scope, not a coincidentally equal account ID.
     *
     * @return HasManyThrough<GameCharacter, UserGameAccountLink, $this>
     */
    public function gameCharacters(): HasManyThrough
    {
        return $this->hasManyThrough(GameCharacter::class, UserGameAccountLink::class,
            'user_id', 'external_account_id', 'id', 'external_account_id')
            ->whereColumn('game_characters.server_key', 'user_game_account_links.server_key')
            ->whereColumn('game_characters.driver_key', 'user_game_account_links.driver_key')
            ->whereColumn('game_characters.driver_profile', 'user_game_account_links.driver_profile');
    }

    /**
     * Resolve the newest successful public login event for admin read-model views.
     *
     * @return HasOne<UserLoginEvent, $this>
     */
    public function latestLoginEvent(): HasOne
    {
        return $this->hasOne(UserLoginEvent::class)
            ->latestOfMany('logged_in_at');
    }

    /**
     * Link one-time email verification tokens issued for this public user.
     *
     * @return HasMany<UserEmailVerificationToken, $this>
     */
    public function emailVerificationTokens(): HasMany
    {
        return $this->hasMany(UserEmailVerificationToken::class);
    }

    /**
     * Link one-time confirmation tokens for authenticated password changes.
     *
     * @return HasMany<UserPasswordChangeToken, $this>
     */
    public function passwordChangeTokens(): HasMany
    {
        return $this->hasMany(UserPasswordChangeToken::class);
    }

    /**
     * Link one-time password reset tokens issued through the guest reset flow.
     *
     * @return HasMany<UserPasswordResetToken, $this>
     */
    public function passwordResetTokens(): HasMany
    {
        return $this->hasMany(UserPasswordResetToken::class);
    }

    /**
     * Link delayed recovery-key rotation requests without exposing the pending hash.
     *
     * @return HasMany<UserRecoveryKeyChangeRequest, $this>
     */
    public function recoveryKeyChangeRequests(): HasMany
    {
        return $this->hasMany(UserRecoveryKeyChangeRequest::class);
    }

    /** @return HasMany<UserTwoFactorResetRequest, $this> */
    public function twoFactorResetRequests(): HasMany
    {
        return $this->hasMany(UserTwoFactorResetRequest::class);
    }

    /**
     * Link authenticated email-change requests without exposing their tokens.
     *
     * @return HasMany<UserEmailChangeRequest, $this>
     */
    public function emailChangeRequests(): HasMany
    {
        return $this->hasMany(UserEmailChangeRequest::class);
    }

    /**
     * Read authenticated and recovery-key email changes through one derived history.
     *
     * @return HasMany<UserEmailChangeHistory, $this>
     */
    public function emailChangeHistory(): HasMany
    {
        return $this->hasMany(UserEmailChangeHistory::class);
    }

    /**
     * Link this canonical LAAC identity to engine accounts without introducing driver-specific user columns.
     *
     * @return HasMany<UserGameAccountLink, $this>
     */
    public function gameAccountLinks(): HasMany
    {
        return $this->hasMany(UserGameAccountLink::class);
    }

    /**
     * Retain sanitized cross-database operation history without credential material.
     *
     * @return HasMany<GameAccountOperation, $this>
     */
    public function gameAccountOperations(): HasMany
    {
        return $this->hasMany(GameAccountOperation::class);
    }

    /** @return HasMany<GameAccountBanControl, $this> */
    public function gameBanControls(): HasMany
    {
        return $this->hasMany(GameAccountBanControl::class);
    }

    /** @return HasMany<GameAccountBanOperation, $this> */
    public function gameBanOperations(): HasMany
    {
        return $this->hasMany(GameAccountBanOperation::class);
    }

    /**
     * Link versioned agreement acceptances required for registration and post-login gates.
     *
     * @return HasMany<UserAgreementAcceptance, $this>
     */
    public function agreementAcceptances(): HasMany
    {
        return $this->hasMany(UserAgreementAcceptance::class);
    }

    /**
     * Link current optional agreement choices without deleting historical acceptance audit rows.
     *
     * @return HasMany<UserAgreementPreference, $this>
     */
    public function agreementPreferences(): HasMany
    {
        return $this->hasMany(UserAgreementPreference::class);
    }

    /** @return HasMany<ShopPointPayment, $this> */
    public function pointPayments(): HasMany
    {
        return $this->hasMany(ShopPointPayment::class);
    }

    /** @return HasMany<ShopOrder, $this> */
    public function shopOrders(): HasMany
    {
        return $this->hasMany(ShopOrder::class);
    }

    /**
     * Link support tickets created by this authenticated public user.
     *
     * @return HasMany<SupportTicket, $this>
     */
    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class, 'public_user_id');
    }

    /**
     * Link support messages authored by this authenticated public user.
     *
     * @return HasMany<SupportTicketMessage, $this>
     */
    public function supportTicketMessages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class, 'author_public_user_id');
    }

    /**
     * Link support attachment metadata uploaded by this authenticated public user.
     *
     * @return HasMany<SupportTicketAttachment, $this>
     */
    public function supportTicketAttachments(): HasMany
    {
        return $this->hasMany(SupportTicketAttachment::class, 'uploaded_by_public_user_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'auth_session_version' => 'integer',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => PublicUserStatus::class,
            'two_factor_enabled_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_last_verified_timestep' => 'integer',
            'recovery_key_generated_at' => 'datetime',
            'recovery_key_last_used_at' => 'datetime',
            'recovery_key_revoked_at' => 'datetime',
        ];
    }

    public function hasPublicTwoFactorAuthentication(): bool
    {
        return filled($this->getRawOriginal('two_factor_secret'))
            && $this->two_factor_confirmed_at !== null;
    }
}
