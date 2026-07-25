<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Admin\Notifications\PublicUserSuspendedNotice;
use App\Application\Auth\Notifications\PublicUserEmailVerificationNotification;
use App\Domain\Account\EmailChangeMethod;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Consent\AgreementKey;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Domain\Support\SupportTicketStatus;
use App\Filament\Resources\PublicUsers\Pages\EditPublicUser;
use App\Filament\Resources\PublicUsers\Pages\ListPublicUsers;
use App\Filament\Resources\PublicUsers\Pages\ViewPublicUser;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Resources\PublicUsers\RelationManagers\EmailChangeHistoryRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\LoginEventsRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\RecoveryKeyChangeRequestsRelationManager;
use App\Filament\Resources\PublicUsers\RelationManagers\SupportTicketsRelationManager;
use App\Filament\Resources\SupportTickets\SupportTicketResource;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Auth\UserEmailChangeHistory;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Auth\UserEmailVerificationToken;
use App\Models\Auth\UserLoginEvent;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\Consent\Agreement;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AgreementSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class PublicUserResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_user_list_page_requires_public_user_view_permission(): void
    {
        $this->seed(AdminRoleSeeder::class);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->superAdmin(), 'admin');

        Livewire::test(ListPublicUsers::class)
            ->assertOk();
    }

    public function test_public_user_list_page_does_not_record_activity_events(): void
    {
        $this->seed(AdminRoleSeeder::class);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->superAdmin(), 'admin');

        Livewire::test(ListPublicUsers::class)
            ->assertOk();

        $this->assertDatabaseCount('admin_user_activity_events', 0);
    }

    public function test_viewing_public_user_records_activity_event_and_displays_read_model(): void
    {
        $this->seed(AdminRoleSeeder::class);
        $this->seed(AgreementSeeder::class);

        $adminUser = $this->superAdmin();
        $publicUser = User::factory()->create([
            'nickname' => 'KnightReader',
            'email' => 'knight-reader@example.com',
            'recovery_key_generated_at' => now(),
        ]);

        $this->acceptServerRules($publicUser);
        UserLoginEvent::factory()->create([
            'user_id' => $publicUser->getKey(),
            'logged_in_at' => now()->setDate(2026, 7, 4)->setTime(17, 1, 23),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->assertOk()
            ->assertSee('KnightReader')
            ->assertSee('Yes')
            ->assertSee(AgreementKey::SERVER_RULES.' (1.0)')
            ->assertSee('2026');

        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::PublicUserViewed->value,
            'target_type' => 'public_user',
            'target_id' => $publicUser->getKey(),
        ]);
    }

    public function test_public_user_detail_exposes_edit_action_for_moderators(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $publicUser = User::factory()->create();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->assertActionVisible('edit');
    }

    public function test_public_user_status_can_be_moderated_with_activity_event(): void
    {
        $this->seed(AdminRoleSeeder::class);
        Notification::fake();

        $adminUser = $this->superAdmin();
        $publicUser = User::factory()->create([
            'status' => PublicUserStatus::Active,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(EditPublicUser::class, ['record' => $publicUser->getKey()])
            ->fillForm([
                'status' => PublicUserStatus::Suspended->value,
                'moderation_reason' => 'Chargeback investigation',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $publicUser->refresh();

        $this->assertSame(PublicUserStatus::Suspended->value, $publicUser->getRawOriginal('status'));
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::PublicUserStatusChanged->value,
            'target_type' => 'public_user',
            'target_id' => $publicUser->getKey(),
        ]);
        Notification::assertSentTo($publicUser, PublicUserSuspendedNotice::class);
    }

    public function test_public_user_detail_can_suspend_user_with_dedicated_action(): void
    {
        $this->seed(AdminRoleSeeder::class);
        Notification::fake();

        $adminUser = $this->publicUserSuspensionAdmin();
        $publicUser = User::factory()->create([
            'status' => PublicUserStatus::Active,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->assertActionVisible('suspendPublicUser')
            ->callAction('suspendPublicUser', [
                'reason' => 'Security review from user detail.',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(PublicUserStatus::Suspended->value, $publicUser->refresh()->getRawOriginal('status'));
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::PublicUserStatusChanged->value,
            'target_type' => 'public_user',
            'target_id' => $publicUser->getKey(),
        ]);
        Notification::assertSentTo($publicUser, PublicUserSuspendedNotice::class);
    }

    public function test_public_user_suspend_notice_is_sent_to_old_mailbox_for_open_recovery_email_report(): void
    {
        $this->seed(AdminRoleSeeder::class);
        Notification::fake();

        $adminUser = $this->publicUserSuspensionAdmin();
        $publicUser = User::factory()->create([
            'email' => 'new-mailbox-owner@example.com',
            'status' => PublicUserStatus::Active,
        ]);
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $publicUser->getKey(),
            'public_access_mode' => SupportTicketPublicAccessMode::ExternalSecurityReporter,
            'category' => SupportTicketCategoryKey::RecoveryKeyEmailChangeSecurity,
            'status' => SupportTicketStatus::WaitingAdmin,
            'contact_email' => 'old-mailbox-owner@example.com',
        ]);
        UserEmailChangeRequest::query()->create([
            'user_id' => $publicUser->getKey(),
            'method' => EmailChangeMethod::RecoveryKey,
            'old_email' => 'old-mailbox-owner@example.com',
            'new_email' => 'new-mailbox-owner@example.com',
            'confirmation_token_hash' => hash('sha256', 'mailbox-confirmation-token'),
            'security_token_hash' => hash('sha256', 'mailbox-security-token'),
            'security_token_ciphertext' => 'mailbox-encrypted-token',
            'status' => EmailChangeRequestStatus::Confirmed,
            'requested_at' => now()->subMinutes(11),
            'expires_at' => now()->addHour(),
            'confirmed_at' => now()->subMinutes(10),
            'support_ticket_id' => $ticket->getKey(),
            'reported_at' => now()->subMinutes(5),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->callAction('suspendPublicUser', [
                'reason' => 'Security report investigation.',
            ])
            ->assertHasNoActionErrors();

        Notification::assertSentTo($publicUser, PublicUserSuspendedNotice::class);
        Notification::assertSentOnDemand(
            PublicUserSuspendedNotice::class,
            function (
                PublicUserSuspendedNotice $notification,
                array $channels,
                object $notifiable,
            ) use ($ticket): bool {
                $mail = $notification->toMail($notifiable);

                return $channels === ['mail']
                    && method_exists($notifiable, 'routeNotificationFor')
                    && $notifiable->routeNotificationFor('mail') === 'old-mailbox-owner@example.com'
                    && is_string($mail->actionUrl)
                    && str_contains($mail->actionUrl, '/support/thread/'.$ticket->getKey().'/');
            },
        );
    }

    public function test_public_user_detail_suspend_action_requires_dedicated_permission(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->recoveryKeyChangeAdmin();
        $publicUser = User::factory()->create([
            'status' => PublicUserStatus::Active,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->assertActionHidden('suspendPublicUser');
    }

    public function test_setting_public_user_back_to_pending_clears_email_verification_timestamp(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $publicUser = User::factory()->create([
            'email_verified_at' => now(),
            'status' => PublicUserStatus::Active,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(EditPublicUser::class, ['record' => $publicUser->getKey()])
            ->fillForm([
                'status' => PublicUserStatus::PendingEmailVerification->value,
                'moderation_reason' => 'Reset activation state',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $publicUser->refresh();

        $this->assertSame(PublicUserStatus::PendingEmailVerification->value, $publicUser->getRawOriginal('status'));
        $this->assertNull($publicUser->email_verified_at);
    }

    public function test_opening_public_user_edit_form_records_activity_event(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $publicUser = User::factory()->create();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(EditPublicUser::class, ['record' => $publicUser->getKey()])
            ->assertOk();

        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::PublicUserEditViewed->value,
            'target_type' => 'public_user',
            'target_id' => $publicUser->getKey(),
        ]);
    }

    public function test_pending_public_user_activation_email_can_be_resent_from_detail_view(): void
    {
        Notification::fake();
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $publicUser = User::factory()->unverified()->create();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->callAction('resendActivation')
            ->assertOk();

        Notification::assertSentTo($publicUser, PublicUserEmailVerificationNotification::class);
        $this->assertSame(1, UserEmailVerificationToken::query()->where('user_id', $publicUser->getKey())->count());
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::PublicUserActivationResent->value,
            'target_type' => 'public_user',
            'target_id' => $publicUser->getKey(),
        ]);
    }

    public function test_pending_public_user_with_stale_verified_timestamp_can_receive_activation_email(): void
    {
        Notification::fake();
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $publicUser = User::factory()->create([
            'email_verified_at' => now(),
            'status' => PublicUserStatus::PendingEmailVerification,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->assertActionVisible('resendActivation')
            ->callAction('resendActivation')
            ->assertOk();

        $publicUser->refresh();

        Notification::assertSentTo($publicUser, PublicUserEmailVerificationNotification::class);
        $this->assertNull($publicUser->email_verified_at);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::PublicUserActivationResent->value,
            'target_type' => 'public_user',
            'target_id' => $publicUser->getKey(),
        ]);
    }

    public function test_public_user_without_moderation_permission_can_view_but_not_edit(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $role = AdminRole::query()->create([
            'key' => 'public_user_reader',
            'name' => 'Public user reader',
        ]);
        $permissionIds = $this->permissionIds([
            AdminPermissionKey::AdminAccess,
            AdminPermissionKey::PublicUsersView,
        ]);
        $role->permissions()->sync($permissionIds);

        $adminUser = AdminUser::factory()->create();
        $adminUser->roles()->attach($role);
        $publicUser = User::factory()->create();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        $this->assertTrue($adminUser->hasAdminPermission(AdminPermissionKey::PublicUsersView->value));
        $this->assertFalse($adminUser->hasAdminPermission(AdminPermissionKey::PublicUsersModerate->value));
        $this->assertTrue(PublicUserResource::canView($publicUser));
        $this->assertFalse(PublicUserResource::canEdit($publicUser));

        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->assertActionHidden('edit');
    }

    public function test_recovery_key_stop_permission_controls_public_user_stop_action(): void
    {
        Notification::fake();
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->recoveryKeyChangeAdmin();
        $publicUser = User::factory()->create([
            'recovery_key_hash' => Hash::make('AAAA-BBBB-CCCC-DDDD-EEEE-FFFF'),
            'recovery_key_generated_at' => now()->subDay(),
        ]);
        $changeRequest = UserRecoveryKeyChangeRequest::query()->create([
            'user_id' => $publicUser->getKey(),
            'new_recovery_key_hash' => Hash::make('BBBB-CCCC-DDDD-EEEE-FFFF-GGGG'),
            'status' => RecoveryKeyChangeStatus::Pending,
            'requested_at' => now(),
            'activates_at' => now()->addDay(),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        $this->assertFalse($adminUser->hasAdminPermission(AdminPermissionKey::PublicUsersModerate->value));
        $this->assertTrue($adminUser->hasAdminPermission(AdminPermissionKey::PublicUsersRecoveryKeyChangesStop->value));

        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->assertActionVisible('stopRecoveryKeyChange')
            ->callAction('stopRecoveryKeyChange')
            ->assertHasNoActionErrors();

        $this->assertSame(RecoveryKeyChangeStatus::Cancelled, $changeRequest->refresh()->status);
    }

    public function test_public_user_detail_shows_account_activity_relation_grids_with_five_latest_records(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $publicUser = User::factory()->create();
        $otherUser = User::factory()->create();

        $loginEvents = collect(range(1, 6))
            ->map(fn (int $index): UserLoginEvent => UserLoginEvent::factory()->create([
                'user_id' => $publicUser->getKey(),
                'ip_address' => "10.0.0.{$index}",
                'logged_in_at' => now()->subMinutes(10 - $index),
            ]));
        UserLoginEvent::factory()->create([
            'user_id' => $otherUser->getKey(),
            'ip_address' => '10.0.1.1',
            'logged_in_at' => now(),
        ]);

        $recoveryKeyChanges = collect(range(1, 6))
            ->map(fn (int $index): UserRecoveryKeyChangeRequest => UserRecoveryKeyChangeRequest::query()->create([
                'user_id' => $publicUser->getKey(),
                'new_recovery_key_hash' => Hash::make("RK-{$index}"),
                'status' => RecoveryKeyChangeStatus::Pending,
                'requested_at' => now()->subMinutes(10 - $index),
                'activates_at' => now()->addDays($index),
            ]));
        UserRecoveryKeyChangeRequest::query()->create([
            'user_id' => $otherUser->getKey(),
            'new_recovery_key_hash' => Hash::make('OTHER-RK'),
            'status' => RecoveryKeyChangeStatus::Pending,
            'requested_at' => now(),
            'activates_at' => now()->addDay(),
        ]);

        $recoveryEmailRequests = collect(range(1, 6))
            ->map(fn (int $index): UserEmailChangeRequest => UserEmailChangeRequest::query()->create([
                'user_id' => $publicUser->getKey(),
                'method' => EmailChangeMethod::RecoveryKey,
                'old_email' => "old-admin-recovery-email-{$index}@example.com",
                'new_email' => "new-admin-recovery-email-{$index}@example.com",
                'confirmation_token_hash' => hash('sha256', "admin-confirmation-token-{$index}"),
                'security_token_hash' => hash('sha256', "admin-security-token-{$index}"),
                'security_token_ciphertext' => "admin-encrypted-token-{$index}",
                'status' => EmailChangeRequestStatus::Confirmed,
                'requested_at' => now()->subMinutes(11 - $index),
                'expires_at' => now()->addHour(),
                'confirmed_at' => now()->subMinutes(10 - $index),
                'ip_address' => "10.10.1.{$index}",
                'user_agent' => "Admin Recovery Email Browser {$index}",
            ]));
        UserEmailChangeRequest::query()->create([
            'user_id' => $otherUser->getKey(),
            'method' => EmailChangeMethod::RecoveryKey,
            'old_email' => 'other-old-admin-recovery-email@example.com',
            'new_email' => 'other-new-admin-recovery-email@example.com',
            'confirmation_token_hash' => hash('sha256', 'other-admin-confirmation-token'),
            'security_token_hash' => hash('sha256', 'other-admin-security-token'),
            'security_token_ciphertext' => 'other-admin-encrypted-token',
            'status' => EmailChangeRequestStatus::Confirmed,
            'requested_at' => now()->subMinute(),
            'expires_at' => now()->addHour(),
            'confirmed_at' => now(),
        ]);
        UserEmailChangeRequest::query()->create([
            'user_id' => $publicUser->getKey(),
            'method' => EmailChangeMethod::AccountAction,
            'old_email' => 'old-account-action@example.com',
            'new_email' => 'new-account-action@example.com',
            'confirmation_token_hash' => hash('sha256', 'admin-confirmation-token'),
            'security_token_hash' => hash('sha256', 'admin-security-token'),
            'security_token_ciphertext' => 'encrypted-security-token',
            'status' => EmailChangeRequestStatus::Confirmed,
            'requested_at' => now()->subMinutes(2),
            'expires_at' => now()->addHour(),
            'confirmed_at' => now()->subMinute(),
        ]);

        $supportTickets = collect(range(1, 6))
            ->map(fn (int $index): SupportTicket => SupportTicket::factory()->create([
                'public_user_id' => $publicUser->getKey(),
                'subject' => "Public user ticket {$index}",
                'last_activity_at' => now()->subMinutes(10 - $index),
            ]));
        SupportTicket::factory()->create([
            'public_user_id' => $otherUser->getKey(),
            'subject' => 'Other user ticket',
            'last_activity_at' => now(),
        ]);
        $recoveryKeySecurityTicket = $supportTickets->firstOrFail();
        $latestRecoveryKeyChange = $recoveryKeyChanges->sortByDesc('requested_at')->firstOrFail();
        $latestRecoveryKeyChange->forceFill([
            'cancellation_support_ticket_id' => $recoveryKeySecurityTicket->getKey(),
        ])->save();
        $emailChangeSecurityTicket = $supportTickets->last();
        $this->assertInstanceOf(SupportTicket::class, $emailChangeSecurityTicket);
        $latestRecoveryEmailRequest = $recoveryEmailRequests->sortByDesc('confirmed_at')->firstOrFail();
        $latestRecoveryEmailRequest->forceFill([
            'support_ticket_id' => $emailChangeSecurityTicket->getKey(),
            'reported_at' => now(),
        ])->save();
        $emailChangeHistory = UserEmailChangeHistory::query()
            ->where('user_id', $publicUser->getKey())
            ->latest('requested_at')
            ->get();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewPublicUser::class, ['record' => $publicUser->getKey()])
            ->assertOk()
            ->assertSee('User Login Events')
            ->assertSee('Recovery Key Change Requests')
            ->assertSee('Email Change History')
            ->assertSee('Support Tickets');

        Livewire::test(LoginEventsRelationManager::class, [
            'ownerRecord' => $publicUser,
            'pageClass' => ViewPublicUser::class,
        ])
            ->assertCanSeeTableRecords($loginEvents->sortByDesc('logged_in_at')->take(5), inOrder: true)
            ->assertCanNotSeeTableRecords([$loginEvents->sortBy('logged_in_at')->first()])
            ->sortTable('logged_in_at', 'asc')
            ->assertCanSeeTableRecords($loginEvents->sortBy('logged_in_at')->take(5), inOrder: true)
            ->assertCanNotSeeTableRecords([$loginEvents->sortByDesc('logged_in_at')->first()]);

        Livewire::test(RecoveryKeyChangeRequestsRelationManager::class, [
            'ownerRecord' => $publicUser,
            'pageClass' => ViewPublicUser::class,
        ])
            ->assertCanSeeTableRecords($recoveryKeyChanges->sortByDesc('requested_at')->take(5), inOrder: true)
            ->assertCanNotSeeTableRecords([$recoveryKeyChanges->sortBy('requested_at')->first()])
            ->assertSee(SupportTicketResource::getUrl('view', ['record' => $recoveryKeySecurityTicket]), false)
            ->sortTable('requested_at', 'asc')
            ->assertCanSeeTableRecords($recoveryKeyChanges->sortBy('requested_at')->take(5), inOrder: true)
            ->assertCanNotSeeTableRecords([$recoveryKeyChanges->sortByDesc('requested_at')->first()]);

        Livewire::test(EmailChangeHistoryRelationManager::class, [
            'ownerRecord' => $publicUser,
            'pageClass' => ViewPublicUser::class,
        ])
            ->assertCanSeeTableRecords($emailChangeHistory->take(5), inOrder: true)
            ->assertCanNotSeeTableRecords([$emailChangeHistory->last()])
            ->assertSee('Account action')
            ->assertSee('Recovery key')
            ->assertSee(SupportTicketResource::getUrl('view', ['record' => $emailChangeSecurityTicket]), false)
            ->sortTable('requested_at', 'asc')
            ->assertCanSeeTableRecords($emailChangeHistory->sortBy('requested_at')->take(5), inOrder: true)
            ->assertCanNotSeeTableRecords([$emailChangeHistory->sortByDesc('requested_at')->first()]);

        Livewire::test(SupportTicketsRelationManager::class, [
            'ownerRecord' => $publicUser,
            'pageClass' => ViewPublicUser::class,
        ])
            ->assertCanSeeTableRecords($supportTickets->sortByDesc('last_activity_at')->take(5), inOrder: true)
            ->assertCanNotSeeTableRecords([$supportTickets->sortBy('last_activity_at')->first()])
            ->sortTable('last_activity_at', 'asc')
            ->assertCanSeeTableRecords($supportTickets->sortBy('last_activity_at')->take(5), inOrder: true)
            ->assertCanNotSeeTableRecords([$supportTickets->sortByDesc('last_activity_at')->first()]);
    }

    private function superAdmin(): AdminUser
    {
        $adminUser = AdminUser::factory()->create();
        $superAdminRole = AdminRole::query()
            ->where('key', AdminRoleKey::SuperAdmin->value)
            ->firstOrFail();

        $adminUser->roles()->attach($superAdminRole);

        return $adminUser;
    }

    private function recoveryKeyChangeAdmin(): AdminUser
    {
        $role = AdminRole::query()->create([
            'key' => 'recovery_key_change_admin',
            'name' => 'Recovery key change admin',
        ]);
        $role->permissions()->sync($this->permissionIds([
            AdminPermissionKey::AdminAccess,
            AdminPermissionKey::PublicUsersView,
            AdminPermissionKey::PublicUsersRecoveryKeyChangesStop,
        ]));

        $adminUser = AdminUser::factory()->create();
        $adminUser->roles()->attach($role);

        return $adminUser;
    }

    private function publicUserSuspensionAdmin(): AdminUser
    {
        $role = AdminRole::query()->create([
            'key' => 'public_user_suspension_admin',
            'name' => 'Public user suspension admin',
        ]);
        $role->permissions()->sync($this->permissionIds([
            AdminPermissionKey::AdminAccess,
            AdminPermissionKey::PublicUsersView,
            AdminPermissionKey::PublicUsersStatusSuspend,
        ]));

        $adminUser = AdminUser::factory()->create();
        $adminUser->roles()->attach($role);

        return $adminUser;
    }

    /**
     * @param  list<AdminPermissionKey>  $permissions
     * @return list<int>
     */
    private function permissionIds(array $permissions): array
    {
        return collect($permissions)
            ->map(fn (AdminPermissionKey $permission): int => (int) AdminPermission::query()
                ->where('key', $permission->value)
                ->value('id'))
            ->all();
    }

    private function acceptServerRules(User $publicUser): void
    {
        $agreement = Agreement::query()
            ->where('key', AgreementKey::SERVER_RULES)
            ->firstOrFail();
        $version = $agreement->versions()->firstOrFail();

        $publicUser->agreementAcceptances()->create([
            'agreement_id' => $agreement->getKey(),
            'agreement_version_id' => $version->getKey(),
            'accepted_at' => now(),
        ]);
    }
}
