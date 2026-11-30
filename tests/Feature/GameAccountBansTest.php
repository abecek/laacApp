<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Admin\PublicUserModerationGuard;
use App\Application\Auth\AuthSessionVersion;
use App\Application\Auth\CreateEmailVerificationToken;
use App\Application\Auth\Exceptions\EmailVerificationTokenInvalidException;
use App\Application\Auth\Notifications\PublicUserEmailVerificationNotification;
use App\Application\Auth\ResendPublicUserEmailVerification;
use App\Application\Auth\VerifyPublicUserEmail;
use App\Application\GameBan\FinalizeGameBan;
use App\Application\GameBan\FindGameBanImposition;
use App\Application\GameBan\GameBanConfiguration;
use App\Application\GameBan\ListGameBanHistory;
use App\Application\GameBan\ManageGameAccountBan;
use App\Application\GameBan\ReadAccountGameBan;
use App\Application\GameBan\ReadPublicGameBan;
use App\Application\GameBan\SynchronizeGameAccountBans;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameDriver\GameSyncLock;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameAccount\GameAccountLinkStatus;
use App\Domain\GameBan\GameBanAction;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanHistoryRecord;
use App\Domain\GameBan\GameBanIdentity;
use App\Domain\GameBan\GameBanPendingException;
use App\Domain\GameBan\GameBanRecord;
use App\Domain\GameDriver\GameSyncDataset;
use App\Domain\GameDriver\GameSyncStatus;
use App\Filament\Resources\AdminUsers\AdminUserResource;
use App\Filament\Resources\GameBanOperations\GameBanOperationResource;
use App\Filament\Resources\GameBanOperations\Pages\ListGameBanOperations;
use App\Filament\Resources\GameBans\GameBanResource;
use App\Filament\Resources\GameBans\Pages\ListGameBans;
use App\Filament\Resources\PublicUsers\Pages\EditPublicUser;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Resources\PublicUsers\RelationManagers\CurrentGameBanRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\GameBanHistoryRelationManager;
use App\Filament\Tables\Columns\ReasonColumn;
use App\Livewire\Public\Auth\LoginForm;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\GameBan\GameAccountBan;
use App\Models\GameBan\GameAccountBanControl;
use App\Models\GameBan\GameAccountBanHistory;
use App\Models\GameBan\GameAccountBanOperation;
use App\Models\GameBan\GameBanNotification;
use App\Models\GameDriver\GameCharacter;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Tests\Support\GameDriver\FakeGameBanDriver;
use Tests\TestCase;

class GameAccountBansTest extends TestCase
{
    use RefreshDatabase;

    private FakeGameBanDriver $driver;

    private User $user;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->seed(AdminRoleSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        config()->set([
            'game-driver.driver' => 'fake-bans', 'game-driver.profile' => 'fake-v1',
            'game-account-bans.sync_enabled' => true, 'game-account-bans.access_mode' => 'read_write',
            'game-account-bans.moderator_character_id' => 99,
            'game-account-bans.public_badge' => false,
        ]);
        $this->driver = new FakeGameBanDriver;
        app(GameDriverRegistry::class)->register('fake-bans', fn (): FakeGameBanDriver => $this->driver);
        $this->user = User::factory()->create(['nickname' => 'Tester', 'email' => 'test@example.com']);
        $this->driver->identity = new GameBanIdentity('42', 'TESTER', 'test@example.com');
        $this->user->gameAccountLinks()->create([
            'server_key' => 'primary', 'driver_key' => 'fake-bans', 'driver_profile' => 'fake-v1',
            'external_account_id' => '42', 'status' => GameAccountLinkStatus::Active, 'credentials_managed' => false,
        ]);
        $this->admin = AdminUser::factory()->create();
        $this->admin->roles()->attach(AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->value('id'));
    }

    public function test_ban_shortening_and_lifting_restore_previous_status_and_revoke_sessions(): void
    {
        $this->user->update(['status' => PublicUserStatus::Suspended]);
        $this->impose();
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        $this->assertSame(1, $this->user->auth_session_version);
        $before = $this->driver->bans['42'];
        $this->manageBan(GameBanAction::Shorten, now()->addHour()->timestamp, $before->fingerprint());
        $this->assertSame($before->reason, $this->driver->bans['42']->reason);
        $this->assertSame(now()->addHour()->timestamp, $this->driver->bans['42']->expiresAt);
        $this->manageBan(GameBanAction::Lift, null, $this->driver->bans['42']->fingerprint());
        $this->assertSame(PublicUserStatus::Suspended, $this->user->refresh()->status);
        $this->assertSame(1, $this->user->auth_session_version);
        $this->assertSame([], $this->driver->bans);
        $this->assertDatabaseCount('game_account_ban_controls', 0);
        $this->assertSame(3, GameAccountBanOperation::query()->where('state', 'completed')->count());
    }

    public function test_known_rejection_does_not_change_portal_status_sessions_or_snapshot(): void
    {
        $this->driver->reject = true;
        try {
            $this->impose();
            $this->fail('Expected rejection.');
        } catch (GameBanConflictException) {
            $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
            $this->assertSame(0, $this->user->auth_session_version);
            $this->assertDatabaseCount('game_account_bans', 0);
            $this->assertDatabaseHas('game_account_ban_operations', ['state' => 'failed']);
        }
    }

    public function test_unknown_committed_result_is_verified_by_sync_without_repeating_write(): void
    {
        $this->driver->loseConfirmation = true;
        $this->imposePending();
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->sync();
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        $this->assertSame(1, $this->driver->writes);
        $this->assertDatabaseHas('game_account_ban_operations', ['state' => 'completed']);
        $operation = GameAccountBanOperation::query()->sole();
        app(FinalizeGameBan::class)->finish($operation, $this->driver->bans['42']);
        $this->assertSame(1, $this->user->refresh()->auth_session_version);
    }

    public function test_local_finalization_failure_after_game_commit_is_recoverable(): void
    {
        $this->driver->afterWrite = function (): void {
            GameAccountBanControl::creating(fn () => throw new RuntimeException('Local failure.'));
        };
        $this->imposePending();
        GameAccountBanControl::flushEventListeners();
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->assertDatabaseCount('game_account_ban_controls', 0);
        $this->sync();
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        $this->assertSame(1, $this->driver->writes);
    }

    public function test_source_changed_during_unknown_result_requires_review_not_replay(): void
    {
        $this->driver->loseConfirmation = true;
        $this->imposePending();
        unset($this->driver->bans['42']);
        $this->sync();
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->assertDatabaseHas('game_account_ban_operations', ['state' => 'review']);
        $this->assertSame(1, $this->driver->writes);
    }

    public function test_expiry_and_external_removal_release_only_managed_portal_blocks(): void
    {
        $this->impose();
        $this->travel(3)->days();
        $this->sync();
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->assertDatabaseCount('game_account_bans', 0);
        $this->assertDatabaseCount('game_account_ban_controls', 0);
        unset($this->driver->bans['42']);
        $this->impose();
        unset($this->driver->bans['42']);
        $this->sync();
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
    }

    public function test_rollback_identity_change_does_not_unblock_an_account_automatically(): void
    {
        $this->impose();
        unset($this->driver->bans['42']);
        $this->driver->identity = new GameBanIdentity('42', 'Reused', 'other@example.com');
        $this->sync();
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        $this->assertDatabaseCount('game_account_ban_controls', 1);
    }

    public function test_external_bans_are_respected_and_removal_restores_the_previous_status(): void
    {
        config()->set('game-account-bans.access_mode', 'read');
        $this->driver->bans['42'] = new GameBanRecord('42', 'External', now()->timestamp, 0, '99', 'Game Moderator');
        $this->sync();
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        $this->assertSame(1, $this->user->auth_session_version);
        $this->assertSame('external', GameAccountBanControl::query()->sole()->origin);
        $this->assertSame('Game Moderator', app(ReadAccountGameBan::class)->forUser($this->user)->moderatorName);
        $this->sync();
        $this->assertSame(1, $this->user->refresh()->auth_session_version);
        unset($this->driver->bans['42']);
        $this->sync();
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_external_expiry_restores_suspension_instead_of_unconditionally_activating_user(): void
    {
        $this->user->update(['status' => PublicUserStatus::Suspended]);
        $this->driver->bans['42'] = new GameBanRecord('42', 'External', now()->timestamp,
            now()->addHour()->timestamp, '99');
        $this->sync();
        $this->travel(2)->hours();
        $this->sync();
        $this->assertSame(PublicUserStatus::Suspended, $this->user->refresh()->status);
        $this->assertDatabaseCount('game_account_ban_controls', 0);
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_reason_and_issuer_are_escaped_and_never_include_the_admin_email(): void
    {
        $this->driver->bans['42'] = new GameBanRecord('42', '<script>bad()</script>', now()->timestamp,
            0, '99', '<b>Moderator</b>');
        $this->sync();
        $this->actingAs($this->user->refresh(), 'web')->withSession([
            AuthSessionVersion::PUBLIC_SESSION_KEY => $this->user->auth_session_version,
        ])->get('/account')->assertOk()->assertSee('<script>bad()</script>')
            ->assertDontSee('<script>bad()</script>', false)->assertDontSee('<b>Moderator</b>', false)
            ->assertDontSee($this->admin->email);
    }

    public function test_external_ban_removal_does_not_clear_an_older_independent_portal_ban(): void
    {
        $this->user->update(['status' => PublicUserStatus::Banned]);
        $this->driver->bans['42'] = new GameBanRecord('42', 'External', now()->timestamp, 0, '99');
        $this->sync();
        $this->assertSame(PublicUserStatus::Banned, GameAccountBanControl::query()->sole()->previous_status);
        unset($this->driver->bans['42']);
        $this->sync();
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        $this->assertDatabaseCount('game_account_ban_controls', 0);
    }

    public function test_external_ban_requires_exact_identity_and_an_active_local_link(): void
    {
        $this->driver->bans['42'] = new GameBanRecord('42', 'External', now()->timestamp, 0, '99');
        $this->driver->identity = new GameBanIdentity('42', 'Someone else', 'other@example.com');
        $this->sync();
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->assertDatabaseCount('game_account_ban_controls', 0);
        $this->user->gameAccountLinks()->delete();
        $this->driver->identity = new GameBanIdentity('42', 'Tester', 'test@example.com');
        $this->sync();
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
    }

    public function test_external_change_updates_details_and_transfers_control_without_clearing_previous_status(): void
    {
        $this->user->update(['status' => PublicUserStatus::Suspended]);
        $this->impose();
        $this->driver->bans['42'] = new GameBanRecord('42', 'New external reason', now()->timestamp, 0, '99', 'GM');
        $this->sync();
        $control = GameAccountBanControl::query()->sole();
        $this->assertSame('external', $control->origin);
        $this->assertSame('New external reason', $control->ban_reason);
        $this->assertSame(PublicUserStatus::Suspended, $control->previous_status);
        $this->assertSame(1, $this->user->refresh()->auth_session_version);
        unset($this->driver->bans['42']);
        $this->sync();
        $this->assertSame(PublicUserStatus::Suspended, $this->user->refresh()->status);
    }

    public function test_external_bans_cannot_be_shortened_or_lifted_through_managed_actions(): void
    {
        $this->driver->bans['42'] = new GameBanRecord('42', 'External', now()->timestamp, 0, '99');
        $this->sync();
        $this->expectException(GameBanConflictException::class);
        $this->manageBan(GameBanAction::Lift, null, $this->driver->bans['42']->fingerprint());
    }

    public function test_owner_can_log_in_to_private_details_but_cannot_use_account_actions(): void
    {
        $this->impose();
        Livewire::test(LoginForm::class)->set('identifier', $this->user->email)->set('password', 'password')
            ->set('redirectUrl', '/account/security')->call('login')->assertRedirect('/account');
        $this->assertAuthenticatedAs($this->user, 'web');
        $this->get('/account')->assertOk()->assertSee('Test reason')->assertSee($this->admin->nickname)
            ->assertSee('Your account is banned')->assertDontSee('Edit Profile');
        $this->get('/account/security')->assertRedirect('/account');
        $this->post('/account/agreements', [])->assertRedirect('/account');
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest('web');
    }

    public function test_ban_card_escapes_full_multiline_reason_and_keeps_permanent_and_stale_details(): void
    {
        $reason = "<script>alert('test')</script>\n".str_repeat('x', 200);
        app(ManageGameAccountBan::class)->execute($this->admin, $this->user, GameBanAction::Impose, $reason, 0);
        $this->travel(20)->minutes();
        Livewire::test(LoginForm::class)->set('identifier', $this->user->email)->set('password', 'password')
            ->call('login')->assertRedirect('/account');
        $this->get('/account')->assertOk()->assertSee($reason)->assertDontSee($reason, false)
            ->assertSee('Permanent')->assertSee('Last confirmed ban details.')
            ->assertSee('aria-labelledby="account-ban-title"', false)
            ->assertSeeInOrder(['Your account is banned', 'Ban reason', 'Banned by', 'Ban expires', 'Logout']);
    }

    public function test_a_previously_opened_livewire_form_cannot_mutate_a_restricted_ban_session(): void
    {
        $this->user->update(['country_code' => 'GB']);
        $page = $this->actingAs($this->user, 'web')->get('/account/profile')->assertOk();
        preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
        $snapshot = null;
        foreach ($matches[1] as $encoded) {
            $candidate = html_entity_decode($encoded, ENT_QUOTES);
            $decoded = json_decode($candidate, true, flags: JSON_THROW_ON_ERROR);
            if (($decoded['memo']['name'] ?? '') === 'public.account.profile-form') {
                $snapshot = $candidate;
            }
        }
        $this->assertIsString($snapshot);
        $this->impose();
        $this->actingAs($this->user->refresh(), 'web')->withSession([
            AuthSessionVersion::PUBLIC_SESSION_KEY => $this->user->auth_session_version,
        ])->withHeader('X-Livewire', 'true')->postJson(Livewire::getUpdateUri(), ['components' => [[
            'snapshot' => $snapshot, 'updates' => ['countryCode' => 'PL'],
            'calls' => [['path' => '', 'method' => 'save', 'params' => []]],
        ]]])->assertRedirect('/account');
        $this->assertSame('GB', $this->user->refresh()->country_code);
    }

    public function test_ban_view_is_localized_and_does_not_require_new_agreements_or_mfa_enrollment(): void
    {
        $this->impose();
        config()->set(['public-two-factor.enabled' => true, 'public-two-factor.required' => true]);
        $this->actingAs($this->user->refresh(), 'web')->withSession([
            AuthSessionVersion::PUBLIC_SESSION_KEY => $this->user->auth_session_version,
        ])->get('/pl/account')->assertOk()->assertSee('Twoje konto jest zbanowane');
    }

    public function test_existing_mfa_is_still_required_to_read_the_private_ban_reason(): void
    {
        config()->set('public-two-factor.enabled', true);
        $secret = app(Google2FA::class)->generateSecretKey(16);
        $this->user->forceFill([
            'two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_enabled_at' => now(),
        ])->save();
        $this->impose();
        $login = Livewire::test(LoginForm::class)->set('identifier', $this->user->email)->set('password', 'password')
            ->call('login')->assertSet('needsTwoFactor', true);
        $this->assertGuest('web');
        $this->get('/account')->assertRedirect();
        $login->set('twoFactorCode', app(Google2FA::class)->getCurrentOtp($secret))->call('verifyTwoFactor')
            ->assertHasNoErrors()->assertRedirect('/account');
        $this->get('/account')->assertOk()->assertSee('Test reason');
    }

    public function test_an_old_session_and_another_user_cannot_read_private_ban_details(): void
    {
        $this->impose();
        $this->actingAs($this->user->refresh(), 'web')->withSession([
            AuthSessionVersion::PUBLIC_SESSION_KEY => 0,
        ])->get('/account')->assertRedirect();
        $other = User::factory()->create();
        $this->assertNull(app(ReadAccountGameBan::class)->forUser($other));
        $this->actingAs($other, 'web')->get('/account')->assertOk()->assertDontSee('Test reason');
    }

    public function test_expired_or_stale_ban_details_remain_visible_until_source_verification(): void
    {
        $this->impose();
        $this->travel(3)->days();
        $details = app(ReadAccountGameBan::class)->forUser($this->user->refresh());
        $this->assertTrue($details->verificationOverdue);
        $this->assertSame('Test reason', $details->reason);
        $this->assertTrue(app(ReadAccountGameBan::class)->allowsRestrictedLogin($this->user));
    }

    public function test_stale_modal_cannot_override_a_newer_ban_decision(): void
    {
        $this->impose();
        $stale = $this->driver->bans['42']->fingerprint();
        $this->manageBan(GameBanAction::Shorten, now()->addHour()->timestamp, $stale);
        $this->expectException(GameBanConflictException::class);
        $this->manageBan(GameBanAction::Lift, null, $stale);
    }

    public function test_pending_and_banned_users_cannot_bypass_workflow_through_status_edit(): void
    {
        $this->driver->loseConfirmation = true;
        $this->imposePending();
        $this->expectException(ValidationException::class);
        app(PublicUserModerationGuard::class)->assertCanChangeStatus($this->user, PublicUserStatus::Suspended->value);
    }

    public function test_manual_setting_banned_is_rejected_even_for_an_active_user(): void
    {
        $this->expectException(ValidationException::class);
        app(PublicUserModerationGuard::class)->assertCanChangeStatus($this->user, PublicUserStatus::Banned->value);
    }

    public function test_dry_run_preserves_all_projection_journal_checkpoint_and_portal_state(): void
    {
        $this->driver->loseConfirmation = true;
        $this->imposePending();
        $this->assertSame(GameSyncStatus::Completed, app(SynchronizeGameAccountBans::class)->synchronize(true)->status);
        $this->assertDatabaseCount('game_sync_runs', 0);
        $this->assertDatabaseCount('game_sync_checkpoints', 0);
        $this->assertDatabaseCount('game_account_bans', 0);
        $this->assertDatabaseHas('game_account_ban_operations', ['state' => 'pending']);
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
    }

    public function test_failure_and_overflow_preserve_the_last_successful_snapshot(): void
    {
        $this->impose();
        $this->driver->unavailable = true;
        $result = app(SynchronizeGameAccountBans::class)->synchronize(false);
        $this->assertSame(GameSyncStatus::Failed, $result->status);
        $this->assertStringNotContainsString('Sensitive', $result->message);
        $this->assertDatabaseCount('game_account_bans', 1);
        $this->driver->unavailable = false;
        config()->set('game-account-bans.maximum_rows', 1);
        $this->driver->bans['43'] = new GameBanRecord('43', 'Other', now()->timestamp, 0, '99');
        $this->assertSame(GameSyncStatus::Failed, app(SynchronizeGameAccountBans::class)->synchronize(false)->status);
        $this->assertDatabaseCount('game_account_bans', 1);
    }

    public function test_public_badge_uses_fresh_local_snapshot_only_and_never_exposes_reason(): void
    {
        $this->impose();
        $character = new GameCharacter([
            'server_key' => 'primary', 'driver_key' => 'fake-bans', 'driver_profile' => 'fake-v1',
            'external_account_id' => '42',
        ]);
        $reader = app(ReadPublicGameBan::class);
        $this->assertFalse($reader->forCharacter($character));
        config()->set('game-account-bans.public_badge', true);
        $this->assertTrue($reader->forCharacter($character));
        $this->travel(20)->minutes();
        $this->assertFalse($reader->forCharacter($character));
    }

    public function test_duration_presets_fill_utc_expiry_without_submitting_the_ban(): void
    {
        $this->actingAs($this->admin, 'admin');
        $modal = Livewire::test(ViewPublicUser::class, ['record' => $this->user->id])
            ->mountAction('gameBan_impose');
        foreach ([3, 7, 14, 30] as $days) {
            $modal->callAction(TestAction::make('banFor'.$days.'Days')
                ->schemaComponent('expires_at', 'mountedActionSchema0'))
                ->assertSet('mountedActions.0.data.expires_at',
                    now('UTC')->addDays($days)->startOfMinute()->format('Y-m-d H:i'));
            $this->assertSame(0, $this->driver->writes);
            $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        }
        $modal->set('mountedActions.0.data.reason', 'Preset duration test')->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame(now('UTC')->addDays(30)->startOfMinute()->timestamp, $this->driver->bans['42']->expiresAt);
    }

    public function test_all_ban_listings_format_dates_consistently_in_utc(): void
    {
        $this->impose();
        $this->actingAs($this->admin, 'admin');
        $owner = ['ownerRecord' => $this->user->refresh(), 'pageClass' => ViewPublicUser::class];
        foreach ([
            [ListGameBans::class, [], ['banned_at', 'expires_at'], ['observed_at']],
            [ListGameBanOperations::class, [], ['before_expires_at', 'after_expires_at'], ['created_at', 'updated_at']],
            [CurrentGameBanRelationManager::class, $owner, ['banned_at', 'expires_at'], ['observed_at']],
            [GameBanHistoryRelationManager::class, $owner, ['after_expires_at'], ['created_at']],
        ] as [$component, $props, $epochFields, $dateFields]) {
            $page = Livewire::test($component, $props)->instance();
            assert($page instanceof HasTable);
            $record = $page->getTable()->getQuery()->firstOrFail();
            foreach (array_merge($epochFields, $dateFields) as $field) {
                $column = $page->getTable()->getColumn($field);
                $this->assertInstanceOf(TextColumn::class, $column);
                $column->record($record);
                $this->assertStringContainsString('(UTC)', $column->getLabel());
                if (in_array($field, $epochFields, true)) {
                    $this->assertSame('2026-11-07 11:34:56', $column->formatState(1794051296));
                    if ($field !== 'banned_at') {
                        $this->assertSame('Permanent', $column->formatState(0));
                    }

                    continue;
                }
                $date = now('UTC')->setDate(2026, 11, 7)->setTime(12, 54, 56)->timezone('Europe/Warsaw');
                $this->assertSame('UTC', $column->getTimezone());
                $this->assertSame('2026-11-07 12:54:56', $column->formatState($date));
            }
        }
    }

    public function test_all_ban_listings_use_the_same_reason_preview_and_full_tooltip(): void
    {
        $reason = str_repeat('Zażółć gęślą jaźń. ', 10);
        app(ManageGameAccountBan::class)->execute($this->admin, $this->user, GameBanAction::Impose,
            $reason, now()->addDay()->timestamp);
        $reason = trim($reason);
        $this->actingAs($this->admin, 'admin');
        $owner = ['ownerRecord' => $this->user->refresh(), 'pageClass' => ViewPublicUser::class];
        foreach ([
            [ListGameBans::class, [], 'reason'],
            [ListGameBanOperations::class, [], 'change_reason'],
            [CurrentGameBanRelationManager::class, $owner, 'ban_reason'],
            [GameBanHistoryRelationManager::class, $owner, 'change_reason'],
        ] as [$component, $props, $field]) {
            $page = Livewire::test($component, $props)->instance();
            assert($page instanceof HasTable);
            $record = $page->getTable()->getQuery()->first();
            $column = $page->getTable()->getColumn($field);
            $this->assertInstanceOf(ReasonColumn::class, $column);
            $column->record($record);
            $this->assertSame(Str::limit($reason, 50), $column->formatState($column->getState()));
            $this->assertSame($reason, $column->getTooltip());
        }
        $this->assertSame($reason, GameAccountBan::query()->sole()->reason);
        $this->assertSame($reason, GameAccountBanOperation::query()->sole()->change_reason);
    }

    public function test_issuer_links_are_consistent_and_keep_the_original_admin_after_shortening(): void
    {
        $this->impose();
        $issuer = $this->admin;
        $this->admin = AdminUser::factory()->create();
        $this->admin->roles()->attach($issuer->roles->modelKeys());
        $this->manageBan(GameBanAction::Shorten, now()->addHour()->timestamp, $this->driver->bans['42']->fingerprint());
        $this->actingAs($this->admin, 'admin');
        $this->assertIssuerUrls(AdminUserResource::getUrl('view', ['record' => $issuer]));
        $issuer->delete();
        $this->assertIssuerUrls(null);
    }

    public function test_issuer_links_require_admin_view_permission_in_every_ban_table(): void
    {
        $this->impose();
        $reader = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'ban-user-reader', 'name' => 'Ban user reader']);
        $role->permissions()->attach(AdminPermission::query()->whereIn('key', [
            AdminPermissionKey::PublicUsersView, AdminPermissionKey::GameBansView,
        ])->get());
        $reader->roles()->attach($role);
        $this->actingAs($reader, 'admin');
        $this->assertIssuerUrls(null);
    }

    public function test_legacy_imposition_backfill_uses_exact_fingerprint_chains_and_refuses_ambiguity(): void
    {
        $this->impose();
        $imposed = GameAccountBanOperation::query()->sole();
        $this->manageBan(GameBanAction::Shorten, now()->addHour()->timestamp, $this->driver->bans['42']->fingerprint());
        $control = GameAccountBanControl::query()->sole();
        $finder = app(FindGameBanImposition::class);
        $this->assertSame($imposed->id, $finder->find($control)?->id);
        $control->update(['imposition_operation_id' => null]);
        $migration = require database_path('migrations/2026_11_07_000004_link_game_ban_controls_to_impositions.php');
        $migration->down();
        $migration->up();
        $this->assertEquals($imposed->id, $control->refresh()->imposition_operation_id);
        $shortened = GameAccountBanOperation::query()->where('action', GameBanAction::Shorten)->sole();
        $duplicate = $shortened->replicate();
        $duplicate->save();
        $this->assertNull($finder->find($control));
        $duplicate->delete();
        $shortened->update(['before_fingerprint' => $shortened->after_fingerprint]);
        $this->assertNull($finder->find($control));
        $control->update(['source_fingerprint' => str_repeat('0', 64)]);
        $this->assertNull($finder->find($control));
    }

    public function test_an_external_issuer_is_not_linked_to_a_same_named_laac_admin(): void
    {
        $this->driver->bans['42'] = new GameBanRecord(
            '42', 'External', now()->timestamp, 0, '99', $this->admin->nickname,
        );
        $this->sync();
        $this->actingAs($this->admin, 'admin');
        $page = Livewire::test(ListGameBans::class)->instance();
        assert($page instanceof HasTable);
        $record = GameBanResource::getEloquentQuery()->sole();
        $this->assertNull($page->getTable()->getColumn('issuer_name')->record($record)->getUrl());
        $current = Livewire::test(CurrentGameBanRelationManager::class, [
            'ownerRecord' => $this->user->refresh(), 'pageClass' => ViewPublicUser::class,
        ])->instance();
        assert($current instanceof HasTable);
        $control = GameAccountBanControl::query()->with('imposition.admin')->sole();
        $this->assertNull($current->getTable()->getColumn('moderator_name')->record($control)->getUrl());
    }

    public function test_user_view_shows_current_ban_and_retains_only_confirmed_impositions_in_history(): void
    {
        $this->impose();
        $imposed = GameAccountBanOperation::query()->sole();
        $control = GameAccountBanControl::query()->sole();
        $this->actingAs($this->admin, 'admin');
        Livewire::test(ViewPublicUser::class, ['record' => $this->user->id])->assertSee('Game Bans');
        $props = ['ownerRecord' => $this->user->refresh(), 'pageClass' => ViewPublicUser::class];
        Livewire::test(CurrentGameBanRelationManager::class, $props)->assertCanSeeTableRecords([$control])
            ->assertSee('Test reason')->assertSee($this->admin->nickname)->assertSee('Expires at (UTC)');
        $this->manageBan(GameBanAction::Shorten, now()->addHour()->timestamp, $this->driver->bans['42']->fingerprint());
        $this->manageBan(GameBanAction::Lift, null, $this->driver->bans['42']->fingerprint());
        $excluded = [];
        foreach (['failed', 'pending', 'review'] as $state) {
            $copy = $imposed->replicate();
            $copy->forceFill(['state' => $state, 'change_reason' => 'Not a confirmed ban'])->save();
            $excluded[] = $copy;
        }
        foreach (['user_id' => User::factory()->create()->id, 'driver_profile' => 'other-v1'] as $field => $value) {
            $copy = $imposed->replicate();
            $copy->forceFill([$field => $value, 'change_reason' => 'Unrelated ban'])->save();
            $excluded[] = $copy;
        }
        $props['ownerRecord'] = $this->user->refresh();
        Livewire::test(GameBanHistoryRelationManager::class, $props)->assertCanSeeTableRecords([$imposed])
            ->assertCanNotSeeTableRecords($excluded)->assertCountTableRecords(1)
            ->assertSee('Test reason')->assertSee($this->admin->nickname)->assertSee('Original expiry (UTC)');
        Livewire::test(CurrentGameBanRelationManager::class, $props)->assertCountTableRecords(0);
    }

    public function test_user_ban_history_is_paginated_and_preserves_the_captured_issuer_label(): void
    {
        $this->impose();
        $original = GameAccountBanOperation::query()->sole();
        foreach (range(1, 5) as $offset) {
            $copy = $original->replicate();
            $copy->forceFill(['created_at' => now()->subDays($offset)])->save();
        }
        $issuer = $this->admin->nickname;
        $this->admin->update(['nickname' => 'RenamedModerator']);
        $this->actingAs($this->admin->refresh(), 'admin');
        $history = Livewire::test(GameBanHistoryRelationManager::class, [
            'ownerRecord' => $this->user->refresh(), 'pageClass' => ViewPublicUser::class,
        ])->assertCountTableRecords(6);
        $history->assertTableColumnStateSet('issuer_name', $issuer, record: $original);
        $last = GameAccountBanOperation::query()->oldest('created_at')->firstOrFail();
        $manager = $history->instance();
        assert($manager instanceof GameBanHistoryRelationManager);
        $history->assertCanNotSeeTableRecords([$last])
            ->call('gotoPage', 2, $manager->getTablePaginationPageName())
            ->assertCanSeeTableRecords([$last]);
    }

    public function test_external_bans_are_visible_as_current_but_not_fabricated_as_historical_laac_bans(): void
    {
        $this->driver->bans['42'] = new GameBanRecord('42', 'External reason', now()->timestamp, 0, '99', 'TFS GM');
        $this->sync();
        $this->actingAs($this->admin, 'admin');
        $props = ['ownerRecord' => $this->user->refresh(), 'pageClass' => ViewPublicUser::class];
        Livewire::test(CurrentGameBanRelationManager::class, $props)->assertCountTableRecords(1)
            ->assertSee('External reason')->assertSee('TFS GM')->assertSee('Permanent');
        Livewire::test(GameBanHistoryRelationManager::class, $props)->assertCountTableRecords(0);
    }

    public function test_user_ban_sections_require_both_permissions_and_are_not_shown_on_edit(): void
    {
        $this->impose();
        $this->actingAs($this->admin, 'admin');
        foreach ([CurrentGameBanRelationManager::class, GameBanHistoryRelationManager::class] as $manager) {
            $this->assertTrue($manager::canViewForRecord($this->user, ViewPublicUser::class));
            $this->assertFalse($manager::canViewForRecord($this->user, EditPublicUser::class));
        }
        $reader = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'user-only-reader', 'name' => 'User reader']);
        $role->permissions()->attach(
            AdminPermission::query()->where('key', AdminPermissionKey::PublicUsersView)->sole(),
        );
        $reader->roles()->attach($role);
        $this->actingAs($reader, 'admin');
        foreach ([CurrentGameBanRelationManager::class, GameBanHistoryRelationManager::class] as $manager) {
            $this->assertFalse($manager::canViewForRecord($this->user, ViewPublicUser::class));
        }
        Livewire::test(ViewPublicUser::class, ['record' => $this->user->id])->assertDontSee('Test reason');
    }

    public function test_ban_grid_displays_actual_laac_issuer_and_falls_back_to_observed_tfs_issuer(): void
    {
        $this->impose();
        GameAccountBan::query()->update(['moderator_name' => 'Technical TFS Staff']);
        $this->actingAs($this->admin, 'admin');
        Livewire::test(ListGameBans::class)->assertSee('Banned by')->assertSee($this->admin->nickname)
            ->assertTableColumnStateSet('issuer_name', $this->admin->nickname,
                record: GameBanResource::getEloquentQuery()->sole())
            ->assertDontSee('Technical TFS Staff');
        $this->manageBan(GameBanAction::Shorten, now()->addHour()->timestamp, $this->driver->bans['42']->fingerprint());
        Livewire::test(ListGameBans::class)->assertTableColumnStateSet('issuer_name', $this->admin->nickname,
            record: GameBanResource::getEloquentQuery()->sole());
        $this->driver->bans['42'] = new GameBanRecord('42', 'External replacement', now()->timestamp,
            0, '99', 'External Game Master');
        $this->sync();
        Livewire::test(ListGameBans::class)->assertSee('External Game Master')
            ->assertTableColumnStateSet('issuer_name', 'External Game Master',
                record: GameBanResource::getEloquentQuery()->sole());
        GameAccountBan::query()->update(['moderator_name' => null]);
        Livewire::test(ListGameBans::class)->assertSee('Unavailable')
            ->assertTableColumnStateSet('issuer_name', null, record: GameBanResource::getEloquentQuery()->sole());
    }

    public function test_ban_grid_does_not_use_an_issuer_from_a_different_source_scope_or_fingerprint(): void
    {
        $this->impose();
        GameAccountBan::query()->update(['moderator_name' => 'TFS Moderator']);
        $control = GameAccountBanControl::query()->sole();
        foreach (['driver_profile' => 'other-v1', 'source_fingerprint' => str_repeat('0', 64)] as $field => $value) {
            $original = $control->getAttribute($field);
            $control->update([$field => $value]);
            $this->assertNull(GameBanResource::getEloquentQuery()->sole()->laac_moderator_name);
            $control->update([$field => $original]);
        }
    }

    public function test_journal_identifiers_link_to_existing_authorized_records_without_querying_each_cell(): void
    {
        $this->impose();
        $this->actingAs($this->admin, 'admin');
        $page = Livewire::test(ListGameBanOperations::class)->instance();
        assert($page instanceof ListGameBanOperations);
        $grid = $page->getTable();
        $operation = GameBanOperationResource::getEloquentQuery()->sole();
        foreach (['external_account_id', 'user.nickname'] as $column) {
            $this->assertSame(PublicUserResource::getUrl('view', ['record' => $this->user]),
                $grid->getColumn($column)->record($operation)->getUrl());
        }
        $this->assertSame(AdminUserResource::getUrl('view', ['record' => $this->admin]),
            $grid->getColumn('admin_user_id')->record($operation)->getUrl());
        $this->user->gameAccountLinks()->delete();
        $operation->refresh()->load(['user', 'admin', 'gameAccountLink']);
        $this->assertNull($grid->getColumn('external_account_id')->record($operation)->getUrl());
        $this->user->delete();
        $operation->refresh()->load('user');
        $this->assertNull($grid->getColumn('user.nickname')->record($operation)->getUrl());
    }

    public function test_journal_filters_by_each_identifier_action_and_state_and_combines_filters(): void
    {
        $this->impose();
        $wanted = GameAccountBanOperation::query()->sole();
        $other = $wanted->replicate();
        $other->forceFill([
            'external_account_id' => '142', 'user_id' => User::factory()->create()->id,
            'admin_user_id' => AdminUser::factory()->create()->id,
            'action' => GameBanAction::Lift, 'state' => 'failed',
        ])->save();
        $this->actingAs($this->admin, 'admin');
        $grid = Livewire::test(ListGameBanOperations::class);
        foreach (['external_account_id' => '42', 'user_id' => $this->user->id,
            'admin_user_id' => $this->admin->id] as $filter => $value) {
            $grid->resetTableFilters()->filterTable($filter, ['value' => (string) $value])
                ->assertCanSeeTableRecords([$wanted])->assertCanNotSeeTableRecords([$other]);
        }
        $grid->resetTableFilters()->filterTable('action', GameBanAction::Impose->value)
            ->assertCanSeeTableRecords([$wanted])->assertCanNotSeeTableRecords([$other]);
        $grid->resetTableFilters()->filterTable('state', 'failed')
            ->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$wanted]);
        $grid->filterTable('action', GameBanAction::Impose->value)->assertCountTableRecords(0);
        $grid->resetTableFilters()->assertCountTableRecords(2);
        foreach (['external_account_id', 'user_id', 'admin_user_id'] as $filter) {
            $grid->resetTableFilters()->filterTable($filter, ['value' => '1 OR 1=1 --'])
                ->assertCountTableRecords(0);
        }
        $grid->resetTableFilters()->filterTable('external_account_id', ['value' => ' 42 '])
            ->assertCanSeeTableRecords([$wanted])->assertCanNotSeeTableRecords([$other]);
        $grid->resetTableFilters()->filterTable('user_id', ['value' => ' '])->assertCountTableRecords(2);
        $this->assertSame(1, $this->driver->writes, 'Filtering must not perform any game ban writes.');
    }

    public function test_journal_filters_cover_all_actions_states_and_preserve_the_configured_source_scope(): void
    {
        $this->impose();
        $original = GameAccountBanOperation::query()->sole();
        $records = collect([$original]);
        foreach (['pending' => GameBanAction::Shorten, 'review' => GameBanAction::Lift,
            'failed' => GameBanAction::Impose] as $state => $action) {
            $record = $original->replicate();
            $record->forceFill(['state' => $state, 'action' => $action])->save();
            $records->push($record);
        }
        $otherScopes = ['server_key' => 'secondary', 'driver_key' => 'other', 'driver_profile' => 'other-v1'];
        foreach ($otherScopes as $field => $value) {
            $outsideScope = $original->replicate();
            $outsideScope->forceFill([$field => $value])->save();
        }
        $this->actingAs($this->admin, 'admin');
        $grid = Livewire::test(ListGameBanOperations::class)->assertCountTableRecords(4);
        foreach (GameBanAction::cases() as $action) {
            $expected = $records->filter(fn ($record): bool => $record->action === $action);
            $grid->resetTableFilters()->filterTable('action', $action->value)
                ->assertCanSeeTableRecords($expected)->assertCountTableRecords($expected->count());
        }
        foreach (['completed', 'pending', 'review', 'failed'] as $state) {
            $expected = $records->filter(fn ($record): bool => $record->state === $state);
            $grid->resetTableFilters()->filterTable('state', $state)
                ->assertCanSeeTableRecords($expected)->assertCountTableRecords(1);
        }
        $grid->resetTableFilters()->filterTable('external_account_id', ['value' => '42'])
            ->filterTable('user_id', ['value' => (string) $this->user->id])
            ->filterTable('admin_user_id', ['value' => (string) $this->admin->id])
            ->assertCountTableRecords(4)->filterTable('action', GameBanAction::Impose->value)
            ->filterTable('state', 'completed')->assertCanSeeTableRecords([$original])->assertCountTableRecords(1);
    }

    public function test_journal_reader_cannot_follow_identifiers_without_target_view_permissions(): void
    {
        $this->impose();
        $reader = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'journal-reader', 'name' => 'Journal reader']);
        $role->permissions()->attach(AdminPermission::query()->where('key', 'game.bans.view')->sole());
        $reader->roles()->attach($role);
        $this->actingAs($reader, 'admin');
        $page = Livewire::test(ListGameBanOperations::class)->instance();
        assert($page instanceof ListGameBanOperations);
        $grid = $page->getTable();
        $operation = GameBanOperationResource::getEloquentQuery()->sole();
        foreach (['external_account_id', 'user.nickname', 'admin_user_id'] as $column) {
            $this->assertNull($grid->getColumn($column)->record($operation)->getUrl());
        }
    }

    public function test_ban_operation_journal_is_linked_in_admin_navigation_and_requires_view_permission(): void
    {
        $this->actingAs($this->admin, 'admin')->get(GameBanResource::getUrl())->assertOk()
            ->assertSee('href="'.GameBanOperationResource::getUrl().'"', false)->assertSee('Game Ban Operations');
        $this->actingAs(AdminUser::factory()->create(), 'admin')
            ->get(GameBanOperationResource::getUrl())->assertForbidden();
    }

    public function test_admin_grids_and_modal_are_accessible_but_not_mutable_as_crud(): void
    {
        $this->actingAs($this->admin, 'admin');
        Livewire::test(ViewPublicUser::class, ['record' => $this->user->id])
            ->assertActionVisible('gameBan_impose')->mountAction('gameBan_impose')->assertActionMounted();
        $this->impose();
        Livewire::test(ListGameBans::class)->assertCanSeeTableRecords(GameAccountBan::all());
        Livewire::test(ListGameBanOperations::class)->assertCanSeeTableRecords(GameAccountBanOperation::all());
        $this->assertFalse(GameBanResource::canCreate());
        $this->assertFalse(GameBanResource::canEdit(GameAccountBan::query()->sole()));
        $this->assertFalse(GameBanResource::canDelete(GameAccountBan::query()->sole()));
    }

    public function test_no_permission_or_write_opt_in_cannot_mutate_tfs(): void
    {
        $this->admin = AdminUser::factory()->create();
        $this->expectException(GameBanConflictException::class);
        $this->impose();
    }

    public function test_admin_modal_executes_permanent_ban_then_shortening_and_lifting(): void
    {
        $this->actingAs($this->admin, 'admin');
        Livewire::test(ViewPublicUser::class, ['record' => $this->user->id])
            ->callAction('gameBan_impose', data: ['reason' => 'UI test', 'permanent' => true])
            ->assertHasNoActionErrors();
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        $this->assertSame(0, $this->driver->bans['42']->expiresAt);
        Livewire::test(EditPublicUser::class, ['record' => $this->user->id])
            ->assertFormFieldIsDisabled('status')->assertActionHidden('gameBan_impose')
            ->callAction('gameBan_shorten', data: [
                'reason' => 'Reduced after review',
                'expires_at' => now('UTC')->addHour()->startOfMinute()->format('Y-m-d H:i:s'),
            ])->assertHasNoActionErrors();
        $this->assertSame(now()->addHour()->startOfMinute()->timestamp, $this->driver->bans['42']->expiresAt);
        Livewire::test(ViewPublicUser::class, ['record' => $this->user->id])
            ->callAction('gameBan_lift', data: ['reason' => 'Lifted after review'])->assertHasNoActionErrors();
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
    }

    public function test_grid_permission_does_not_authorize_ban_writes_or_user_details(): void
    {
        $reader = AdminUser::factory()->create();
        $role = AdminRole::query()->create(['key' => 'ban-reader', 'name' => 'Ban reader']);
        $permission = AdminPermission::query()->where('key', 'game.bans.view')->sole();
        $role->permissions()->attach($permission);
        $reader->roles()->attach($role);
        $this->actingAs($reader, 'admin');
        Livewire::test(ListGameBans::class)->assertSuccessful();
        Livewire::test(ListGameBanOperations::class)->assertSuccessful();
        Livewire::test(ViewPublicUser::class, ['record' => $this->user->id])->assertForbidden();
        $this->admin = $reader;
        $this->expectException(GameBanConflictException::class);
        $this->impose();
    }

    public function test_empty_moderator_id_blocks_writes_without_disabling_sync(): void
    {
        config()->set('game-account-bans.moderator_character_id', '');
        $this->assertTrue(app(GameBanConfiguration::class)->syncEnabled());
        try {
            $this->impose();
            $this->fail('Ban writes require an explicitly configured moderator character.');
        } catch (GameBanConflictException) {
            $this->assertSame(0, $this->driver->writes);
            $this->assertSame(0, GameAccountBanOperation::query()->count());
            $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        }
    }

    public function test_disabled_writes_and_missing_link_are_rejected_before_source_changes(): void
    {
        config()->set('game-account-bans.access_mode', 'read');
        try {
            $this->impose();
            $this->fail('Writes must respect the disabled configuration flag.');
        } catch (GameBanConflictException) {
            $this->assertSame(0, $this->driver->writes);
        }
        config()->set('game-account-bans.access_mode', 'read_write');
        $this->user->gameAccountLinks()->delete();
        $this->expectException(GameBanConflictException::class);
        $this->impose();
    }

    public function test_shared_dataset_lock_prevents_an_admin_write_while_sync_is_running(): void
    {
        $lock = app(GameSyncLock::class)->acquire(GameSyncDataset::AccountBans);
        $this->assertNotNull($lock);
        try {
            $this->impose();
            $this->fail('Expected a busy rejection.');
        } catch (GameBanConflictException) {
            $this->assertSame(0, $this->driver->writes);
            $this->assertDatabaseCount('game_account_ban_operations', 0);
        } finally {
            $lock->release();
        }
    }

    public function test_no_automatic_release_after_a_newer_portal_session_generation(): void
    {
        $this->impose();
        $this->user->increment('auth_session_version');
        unset($this->driver->bans['42']);
        $this->sync();
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        $this->assertDatabaseCount('game_account_ban_controls', 1);
    }

    public function test_old_activation_link_cannot_clear_a_ban_even_with_a_stale_user_instance(): void
    {
        $this->user->forceFill([
            'status' => PublicUserStatus::PendingEmailVerification, 'email_verified_at' => null,
        ])->save();
        $token = app(CreateEmailVerificationToken::class)->create($this->user);
        $staleUser = $this->user->fresh();
        $this->impose();
        app(VerifyPublicUserEmail::class)->verify($staleUser, $token->rawToken);
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        $this->assertNotNull($this->user->email_verified_at);
        $this->assertNotNull($token->token->refresh()->used_at);
        $this->assertDatabaseCount('game_account_ban_controls', 1);
        $this->assertArrayHasKey('42', $this->driver->bans);
    }

    public function test_unverified_banned_owner_can_resend_verify_and_access_only_ban_details(): void
    {
        Notification::fake();
        $this->user->forceFill([
            'status' => PublicUserStatus::PendingEmailVerification, 'email_verified_at' => null,
        ])->save();
        $this->impose();
        $version = $this->user->refresh()->auth_session_version;
        app(ResendPublicUserEmailVerification::class)->resend($this->user->email);
        Notification::assertSentTo($this->user, PublicUserEmailVerificationNotification::class);
        $notification = Notification::sent($this->user, PublicUserEmailVerificationNotification::class)->sole();
        $url = $notification->toMail($this->user)->actionUrl;
        $this->get($url)->assertOk()->assertSee('Email Verified')
            ->assertDontSee('the account is now active');
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        $this->assertSame($version, $this->user->auth_session_version);
        $this->assertSame(1, $this->driver->writes);
        Livewire::test(LoginForm::class)->set('identifier', $this->user->email)->set('password', 'password')
            ->call('login')->assertRedirect('/account');
        $this->get('/account')->assertOk()->assertSee('Test reason')->assertDontSee('Edit Profile');
        $this->get('/account/security')->assertRedirect('/account');
        $this->manageBan(GameBanAction::Lift, null, $this->driver->bans['42']->fingerprint());
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
    }

    public function test_external_ban_release_respects_email_verified_while_banned(): void
    {
        $this->user->forceFill([
            'status' => PublicUserStatus::PendingEmailVerification, 'email_verified_at' => null,
        ])->save();
        $this->driver->bans['42'] = new GameBanRecord('42', 'External', now()->timestamp, 0, '99');
        $this->sync();
        $token = app(CreateEmailVerificationToken::class)->create($this->user);
        app(VerifyPublicUserEmail::class)->verify($this->user->refresh(), $token->rawToken);
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        unset($this->driver->bans['42']);
        $this->sync();
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->assertSame(0, $this->driver->writes);
    }

    public function test_activation_cannot_change_portal_state_during_pending_ban_verification(): void
    {
        $this->user->forceFill([
            'status' => PublicUserStatus::PendingEmailVerification, 'email_verified_at' => null,
        ])->save();
        $token = app(CreateEmailVerificationToken::class)->create($this->user);
        $this->driver->loseConfirmation = true;
        $this->imposePending();
        $this->expectException(EmailVerificationTokenInvalidException::class);
        app(VerifyPublicUserEmail::class)->verify($this->user->refresh(), $token->rawToken);
    }

    public function test_banned_email_verification_does_not_activate_pending_game_credentials(): void
    {
        $this->user->forceFill(['email_verified_at' => null])->save();
        $this->impose();
        $link = $this->user->gameAccountLinks()->sole();
        $link->update(['status' => GameAccountLinkStatus::PendingEmailVerification, 'credentials_managed' => true]);
        $token = app(CreateEmailVerificationToken::class)->create($this->user);
        $this->get(route('verification.verify', [$this->user, $token->rawToken]))
            ->assertOk()->assertSee('Email Verified');
        $this->assertSame(PublicUserStatus::Banned, $this->user->refresh()->status);
        $this->assertNotNull($this->user->email_verified_at);
        $this->assertSame(GameAccountLinkStatus::PendingEmailVerification, $link->refresh()->status);
        $this->assertSame(1, $this->driver->writes);
    }

    public function test_local_ban_start_is_available_before_source_history_and_survives_lifting(): void
    {
        $this->impose();
        $startedAt = $this->driver->bans['42']->bannedAt;
        $this->assertDatabaseCount('game_account_ban_history', 0);
        $entry = app(ListGameBanHistory::class)->forUser($this->user->id)->sole();
        $this->assertSame($startedAt, $entry->getAttribute('banned_at'));
        $this->assertNull($entry->getAttribute('ended_at'));

        $this->manageBan(GameBanAction::Lift, null, $this->driver->bans['42']->fingerprint());

        $this->assertDatabaseCount('game_account_ban_controls', 0);
        $entry = app(ListGameBanHistory::class)->forUser($this->user->id)->sole();
        $this->assertSame($startedAt, $entry->getAttribute('banned_at'));
    }

    public function test_ban_start_migration_recovers_existing_active_and_archived_bans(): void
    {
        $this->impose();
        $firstBan = $this->driver->bans['42'];
        $firstOperation = GameAccountBanOperation::query()->sole();
        $this->manageBan(GameBanAction::Lift, null, $firstBan->fingerprint());
        $this->driver->history = [new GameBanHistoryRecord('1', $firstBan, now()->timestamp)];
        $this->sync();
        $this->travel(1)->minutes();
        $this->impose();
        $secondBan = $this->driver->bans['42'];
        $secondOperation = GameAccountBanOperation::query()->latest('id')->firstOrFail();

        $migration = require database_path(
            'migrations/2026_11_16_000002_add_banned_at_to_game_account_ban_operations.php',
        );
        $migration->down();
        $migration->up();

        $this->assertSame($firstBan->bannedAt, $firstOperation->refresh()->banned_at);
        $this->assertSame($secondBan->bannedAt, $secondOperation->refresh()->banned_at);
    }

    public function test_imported_history_is_append_only_deduplicated_and_silent(): void
    {
        $row = new GameBanHistoryRecord('1', new GameBanRecord('42', 'Historical',
            now()->subDays(3)->timestamp, 0, '99', 'Old moderator'), now()->subDay()->timestamp);
        $this->driver->history = [$row, $row];
        $this->sync();
        $this->sync();
        $this->assertDatabaseCount('game_account_ban_history', 1);
        $this->assertDatabaseCount('game_ban_notification_outbox', 0);
        $entries = app(ListGameBanHistory::class)->forUser($this->user->id)->get();
        $this->assertCount(1, $entries);
        $this->assertSame('Historical', $entries->first()->getAttribute('change_reason'));
        $this->driver->history = [new GameBanHistoryRecord('999', $row->ban, $row->endedAt + 1)];
        $this->sync();
        $this->assertDatabaseCount('game_account_ban_history', 1);
        $this->assertSame(PublicUserStatus::Active, $this->user->refresh()->status);
        $this->actingAs($this->admin, 'admin');
        Livewire::test(GameBanHistoryRelationManager::class, [
            'ownerRecord' => $this->user, 'pageClass' => ViewPublicUser::class,
        ])->assertCountTableRecords(1)->assertSee('Historical')->assertSee('Old moderator')->assertSee('TFS');
        $this->driver->history = [];
        $this->sync();
        $this->assertDatabaseCount('game_account_ban_history', 1);
    }

    public function test_imported_archive_merges_with_original_laac_ban_even_after_shortening(): void
    {
        $this->impose();
        $original = $this->driver->bans['42'];
        $this->manageBan(GameBanAction::Shorten, now()->addHour()->timestamp, $original->fingerprint());
        $this->manageBan(GameBanAction::Lift, null, $this->driver->bans['42']->fingerprint());
        $this->driver->history = [new GameBanHistoryRecord('1', $original, now()->timestamp)];
        $mailCount = GameBanNotification::query()->count();
        $this->sync();
        $this->sync();
        $this->assertDatabaseCount('game_account_ban_history', 1);
        $entries = app(ListGameBanHistory::class)->forUser($this->user->id)->get();
        $this->assertCount(1, $entries);
        $this->assertSame('LAAC', $entries->first()->getAttribute('source'));
        $this->assertSame(now()->timestamp, $entries->first()->getAttribute('ended_at'));
        $this->assertSame($mailCount, GameBanNotification::query()->count());
    }

    public function test_history_deduplication_does_not_trust_reused_source_ids(): void
    {
        $this->driver->history = [new GameBanHistoryRecord('1', new GameBanRecord('42', 'Old',
            now()->subDays(4)->timestamp, 0, '99'), now()->subDays(3)->timestamp)];
        $this->sync();
        $this->driver->history = [new GameBanHistoryRecord('1', new GameBanRecord('42', 'Different',
            now()->subDays(2)->timestamp, 0, '99'), now()->subDay()->timestamp)];
        $this->sync();
        $this->assertDatabaseCount('game_account_ban_history', 2);
        $this->assertSame(2, app(ListGameBanHistory::class)->forUser($this->user->id)->count());
    }

    public function test_history_dry_run_and_identity_mismatch_do_not_assign_private_records(): void
    {
        $this->driver->history = [new GameBanHistoryRecord('1', new GameBanRecord('42', 'Private',
            now()->subDays(2)->timestamp, 0, '99'), now()->subDay()->timestamp)];
        app(SynchronizeGameAccountBans::class)->synchronize(true);
        $this->assertDatabaseCount('game_account_ban_history', 0);
        $this->driver->identity = new GameBanIdentity('42', 'SomeoneElse', 'other@example.com');
        $this->sync();
        $this->assertNull(GameAccountBanHistory::query()->sole()->getAttribute('user_id'));
        $this->assertSame(0, app(ListGameBanHistory::class)->forUser($this->user->id)->count());
        $this->driver->identity = new GameBanIdentity('42', 'TESTER', 'test@example.com');
        $this->sync();
        $this->assertSame(1, app(ListGameBanHistory::class)->forUser($this->user->id)->count());
    }

    public function test_imported_history_is_never_transferred_to_a_replacement_portal_user(): void
    {
        $this->driver->history = [new GameBanHistoryRecord('1', new GameBanRecord('42', 'Old owner',
            now()->subDays(2)->timestamp, 0, '99'), now()->subDay()->timestamp)];
        $this->sync();
        $oldId = $this->user->id;
        $link = $this->user->gameAccountLinks()->sole()->toArray();
        $this->user->gameAccountLinks()->delete();
        $this->user->delete();
        $newUser = User::factory()->create(['nickname' => 'Tester', 'email' => 'test@example.com']);
        unset($link['id'], $link['user_id'], $link['created_at'], $link['updated_at']);
        $newUser->gameAccountLinks()->create($link);
        $this->sync();
        $this->assertSame($oldId, GameAccountBanHistory::query()->sole()->getAttribute('user_id'));
        $this->assertSame(0, app(ListGameBanHistory::class)->forUser($newUser->id)->count());
    }

    public function test_history_overflow_or_malformed_rows_do_not_partially_publish(): void
    {
        $this->driver->history = [new GameBanHistoryRecord('1', new GameBanRecord('42', 'Invalid',
            now()->timestamp, 0, '99'), now()->subDay()->timestamp)];
        $this->assertSame(GameSyncStatus::Failed, app(SynchronizeGameAccountBans::class)->synchronize(false)->status);
        $this->assertDatabaseCount('game_account_ban_history', 0);
        config()->set('game-account-bans.maximum_rows', 1);
        $row = new GameBanHistoryRecord('1', new GameBanRecord('42', 'Old',
            now()->subDays(2)->timestamp, 0, '99'), now()->subDay()->timestamp);
        config()->set('game-account-bans.history_maximum_rows', 1);
        $this->driver->history = [$row, $row];
        $this->assertSame(GameSyncStatus::Failed, app(SynchronizeGameAccountBans::class)->synchronize(false)->status);
        $this->assertDatabaseCount('game_account_ban_history', 0);
    }

    /** Verify the same original administrator target across the listing and both user detail sections. */
    private function assertIssuerUrls(?string $expected): void
    {
        $owner = ['ownerRecord' => $this->user->refresh(), 'pageClass' => ViewPublicUser::class];
        foreach ([
            [ListGameBans::class, [], 'issuer_name'],
            [CurrentGameBanRelationManager::class, $owner, 'moderator_name'],
            [GameBanHistoryRelationManager::class, $owner, 'issuer_name'],
        ] as [$component, $props, $column]) {
            $page = Livewire::test($component, $props)->instance();
            assert($page instanceof HasTable);
            $record = $page->getTable()->getQuery()->first();
            assert($record instanceof Model);
            $this->assertSame($expected, $page->getTable()->getColumn($column)->record($record)->getUrl());
        }
    }

    private function impose(): void
    {
        $this->manageBan(GameBanAction::Impose, now()->addDays(2)->timestamp);
    }

    private function imposePending(): void
    {
        try {
            $this->impose();
            $this->fail('Expected a pending result.');
        } catch (GameBanPendingException) {
            $this->assertDatabaseHas('game_account_ban_operations', ['state' => 'pending']);
        }
    }

    private function manageBan(GameBanAction $action, ?int $expiry, ?string $fingerprint = null): void
    {
        app(ManageGameAccountBan::class)->execute($this->admin, $this->user->refresh(), $action, 'Test reason',
            $expiry, $fingerprint);
    }

    private function sync(): void
    {
        $result = app(SynchronizeGameAccountBans::class)->synchronize(false);
        $this->assertSame(GameSyncStatus::Completed, $result->status);
    }
}
