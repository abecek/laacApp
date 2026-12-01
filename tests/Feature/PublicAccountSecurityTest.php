<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\Account\ActivatePendingPublicUserRecoveryKeyChanges;
use App\Application\Account\CancelPendingPublicUserRecoveryKeyChange;
use App\Application\Account\Notifications\PublicRecoveryKeyChangeActivatedNotification;
use App\Application\Account\Notifications\PublicRecoveryKeyChangeCancelledNotification;
use App\Application\Account\Notifications\PublicRecoveryKeyChangeRequestedNotification;
use App\Application\Account\Notifications\PublicRecoveryKeyGeneratedNotification;
use App\Application\Account\RecoveryKeyLookupDigester;
use App\Application\Support\Notifications\PublicTicketCreatedNotification;
use App\Domain\Account\EmailChangeMethod;
use App\Domain\Account\EmailChangeRequestStatus;
use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\AdminUserStatus;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Domain\Support\SupportTicketStatus;
use App\Livewire\Public\Account\SecurityRecoveryKeyForm;
use App\Models\AdminUser;
use App\Models\Auth\UserEmailChangeRequest;
use App\Models\Auth\UserLoginEvent;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\Support\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PublicAccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_page_renders_recovery_key_and_login_activity(): void
    {
        $this->withoutVite();
        $user = $this->activeUser([
            'email' => 'security-page@example.com',
            'recovery_key_hash' => Hash::make('AAAA-BBBB-CCCC-DDDD-EEEE-FFFF'),
            'recovery_key_generated_at' => now()->subDay(),
        ]);
        UserLoginEvent::query()->create([
            'user_id' => $user->getKey(),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Feature Test Browser',
            'logged_in_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('account.security'))
            ->assertOk()
            ->assertSee('Security')
            ->assertSee('Generated')
            ->assertSee('Back')
            ->assertSee(route('account.dashboard'), false)
            ->assertSee('127.0.0.1')
            ->assertSee('Feature Test Browser');
    }

    public function test_polish_preview_localizes_account_security_and_recovery_key_dialog(): void
    {
        $this->withoutVite();
        config(['themes.public.preview_enabled' => true]);
        $this->actingAs($this->activeUser())
            ->get('/harbor/pl/account/security')
            ->assertOk()
            ->assertSee('Bezpieczeństwo konta')
            ->assertSee('Klucz odzyskiwania')
            ->assertSee('Zmień hasło')
            ->assertSee('Ostatnie logowania')
            ->assertSee('Historia zmian adresu e-mail')
            ->assertDontSee('Recent Login Activity');

        app()->setLocale('pl');
        Livewire::test(SecurityRecoveryKeyForm::class)
            ->call('confirmInitialGeneration')
            ->assertSee('Wygenerować klucz odzyskiwania?')
            ->assertSee('Tak, wygeneruj klucz odzyskiwania');
    }

    public function test_security_page_shows_public_two_factor_action_only_when_globally_enabled(): void
    {
        $this->withoutVite();
        $user = $this->activeUser();

        config()->set('public-two-factor.enabled', false);
        $this->actingAs($user)
            ->get(route('account.security'))
            ->assertOk()
            ->assertDontSee(route('account.two-factor.setup'), false)
            ->assertDontSee('Two-Factor Authentication');

        config()->set('public-two-factor.enabled', true);
        $this->actingAs($user)
            ->get(route('account.security'))
            ->assertOk()
            ->assertSee(route('account.two-factor.setup'), false)
            ->assertSee('Two-Factor Authentication');
    }

    public function test_security_page_paginates_recovery_key_changes_and_login_activity(): void
    {
        $this->withoutVite();
        $user = $this->activeUserWithRecoveryKey();
        $otherUser = $this->activeUser(['email' => 'other-security-history@example.com']);

        $loginEvents = collect(range(1, 6))
            ->map(fn (int $index): UserLoginEvent => UserLoginEvent::query()->create([
                'user_id' => $user->getKey(),
                'ip_address' => "10.8.1.{$index}",
                'user_agent' => "Security Browser {$index}",
                'logged_in_at' => now()->subMinutes(10 - $index),
            ]));
        UserLoginEvent::query()->create([
            'user_id' => $otherUser->getKey(),
            'ip_address' => '10.8.2.1',
            'user_agent' => 'Other Security Browser',
            'logged_in_at' => now(),
        ]);

        $changeRequests = collect(range(1, 6))
            ->map(fn (int $index): UserRecoveryKeyChangeRequest => UserRecoveryKeyChangeRequest::query()->create([
                'user_id' => $user->getKey(),
                'new_recovery_key_hash' => Hash::make("CHANGE-{$index}"),
                'status' => RecoveryKeyChangeStatus::Pending,
                'requested_at' => now()->subMinutes(10 - $index),
                'activates_at' => now()->addDays($index),
            ]));
        UserRecoveryKeyChangeRequest::query()->create([
            'user_id' => $otherUser->getKey(),
            'new_recovery_key_hash' => Hash::make('OTHER-CHANGE'),
            'status' => RecoveryKeyChangeStatus::Pending,
            'requested_at' => now(),
            'activates_at' => now()->addDay(),
        ]);

        $emailChanges = collect(range(1, 6))
            ->map(fn (int $index): UserEmailChangeRequest => UserEmailChangeRequest::query()->create([
                'user_id' => $user->getKey(),
                'method' => EmailChangeMethod::RecoveryKey,
                'old_email' => "old-security-email-{$index}@example.com",
                'new_email' => "new-security-email-{$index}@example.com",
                'confirmation_token_hash' => hash('sha256', "confirmation-token-{$index}"),
                'security_token_hash' => hash('sha256', "security-token-{$index}"),
                'security_token_ciphertext' => "encrypted-token-{$index}",
                'status' => EmailChangeRequestStatus::Confirmed,
                'requested_at' => now()->subMinutes(11 - $index),
                'expires_at' => now()->addHour(),
                'confirmed_at' => now()->subMinutes(10 - $index),
                'ip_address' => "10.9.1.{$index}",
                'user_agent' => "Recovery Email Browser {$index}",
            ]));
        UserEmailChangeRequest::query()->create([
            'user_id' => $otherUser->getKey(),
            'method' => EmailChangeMethod::RecoveryKey,
            'old_email' => 'other-old-security-email@example.com',
            'new_email' => 'other-new-security-email@example.com',
            'confirmation_token_hash' => hash('sha256', 'other-confirmation-token'),
            'security_token_hash' => hash('sha256', 'other-security-token'),
            'security_token_ciphertext' => 'other-encrypted-token',
            'status' => EmailChangeRequestStatus::Confirmed,
            'requested_at' => now()->subMinute(),
            'expires_at' => now()->addHour(),
            'confirmed_at' => now(),
        ]);

        $oldestLoginEvent = $loginEvents->sortBy('logged_in_at')->firstOrFail();
        $latestLoginEvent = $loginEvents->sortByDesc('logged_in_at')->firstOrFail();
        $oldestChangeRequest = $changeRequests->sortBy('requested_at')->firstOrFail();
        $latestChangeRequest = $changeRequests->sortByDesc('requested_at')->firstOrFail();
        $oldestEmailChange = $emailChanges->sortBy('confirmed_at')->firstOrFail();
        $latestEmailChange = $emailChanges->sortByDesc('confirmed_at')->firstOrFail();
        $securityTicket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'subject' => 'Recovery key email change security ticket',
        ]);
        $latestEmailChange->forceFill([
            'support_ticket_id' => $securityTicket->getKey(),
            'reported_at' => now(),
        ])->save();

        $this->actingAs($user)
            ->get(route('account.security'))
            ->assertOk()
            ->assertSee('Recent Login Activity')
            ->assertSee('Recovery Key Change Requests')
            ->assertSee('Email Change History')
            ->assertSee('recovery_key_changes_page=2#recovery-key-change-requests', false)
            ->assertSee('login_activity_page=2#recent-login-activity', false)
            ->assertSee('email_changes_page=2#email-change-history', false)
            ->assertSee('#'.$latestChangeRequest->getKey())
            ->assertSee((string) $latestEmailChange->new_email)
            ->assertSee('External report #'.$securityTicket->getKey())
            ->assertDontSee(route('account.support.show', $securityTicket), false)
            ->assertDontSee((string) $oldestEmailChange->new_email)
            ->assertSee((string) $latestLoginEvent->user_agent)
            ->assertDontSee((string) $oldestLoginEvent->user_agent)
            ->assertDontSee('Other Security Browser')
            ->assertDontSee('other-new-security-email@example.com');

        $this->actingAs($user)
            ->get(route('account.security', ['recovery_key_changes_page' => 2]))
            ->assertOk()
            ->assertSee('#'.$oldestChangeRequest->getKey())
            ->assertSee((string) $latestLoginEvent->user_agent)
            ->assertDontSee('Other Security Browser');

        $this->actingAs($user)
            ->get(route('account.security', ['login_activity_page' => 2]))
            ->assertOk()
            ->assertSee((string) $oldestLoginEvent->user_agent)
            ->assertSee('#'.$latestChangeRequest->getKey())
            ->assertDontSee('Other Security Browser');

        $this->actingAs($user)
            ->get(route('account.security', ['email_changes_page' => 2]))
            ->assertOk()
            ->assertSee((string) $oldestEmailChange->new_email)
            ->assertSee((string) $latestLoginEvent->user_agent)
            ->assertDontSee('other-new-security-email@example.com');
    }

    public function test_security_page_limits_visible_login_activity_by_configuration(): void
    {
        $this->withoutVite();
        config()->set('accounts.public_login_history.display_limit', 6);

        $user = $this->activeUserWithRecoveryKey();

        $loginEvents = collect(range(1, 7))
            ->map(fn (int $index): UserLoginEvent => UserLoginEvent::query()->create([
                'user_id' => $user->getKey(),
                'ip_address' => "10.8.3.{$index}",
                'user_agent' => "Limited Security Browser {$index}",
                'logged_in_at' => now()->subMinutes(20 - $index),
            ]));

        $oldestVisibleLoginEvent = $loginEvents->sortByDesc('logged_in_at')->slice(5, 1)->firstOrFail();
        $hiddenLoginEvent = $loginEvents->sortBy('logged_in_at')->firstOrFail();

        $this->actingAs($user)
            ->get(route('account.security', ['login_activity_page' => 2]))
            ->assertOk()
            ->assertSee((string) $oldestVisibleLoginEvent->user_agent)
            ->assertDontSee((string) $hiddenLoginEvent->user_agent)
            ->assertDontSee('login_activity_page=3#recent-login-activity', false);
    }

    public function test_initial_recovery_key_generation_stores_only_hash_and_sends_notice(): void
    {
        Notification::fake();
        $user = $this->activeUser(['email' => 'initial-recovery@example.com']);
        $this->actingAs($user);

        $component = Livewire::test(SecurityRecoveryKeyForm::class)
            ->call('generateInitial')
            ->assertSee('Recovery key generated.')
            ->assertSee('Generated at')
            ->assertSee('Generated')
            ->assertSee('Copy')
            ->assertDontSee('Not available');

        $this->assertMatchesRegularExpression(
            '/^RK1-[A-HJ-NP-Z2-9]{4}(?:-[A-HJ-NP-Z2-9]{4}){5}$/',
            (string) $component->get('generatedRecoveryKey'),
        );

        $user->refresh();

        $this->assertNotNull($user->getRawOriginal('recovery_key_hash'));
        $this->assertStringNotContainsString('-', (string) $user->getRawOriginal('recovery_key_hash'));
        $this->assertSame('test-v1', $user->getRawOriginal('recovery_key_lookup_key_id'));
        $this->assertMatchesRegularExpression(
            '/^[a-f0-9]{64}$/',
            (string) $user->getRawOriginal('recovery_key_lookup_digest'),
        );
        $this->assertNotNull($user->getAttribute('recovery_key_generated_at'));
        Notification::assertSentTo($user, PublicRecoveryKeyGeneratedNotification::class);
    }

    public function test_initial_recovery_key_generation_requires_confirmation_modal(): void
    {
        $user = $this->activeUser(['email' => 'confirm-recovery@example.com']);
        $this->actingAs($user);

        Livewire::test(SecurityRecoveryKeyForm::class)
            ->assertSet('showConfirm', false)
            ->call('confirmInitialGeneration')
            ->assertSet('showConfirm', true)
            ->assertSee('Generate recovery key?')
            ->call('cancelInitialGeneration')
            ->assertSet('showConfirm', false);

        $this->assertNull($user->refresh()->getRawOriginal('recovery_key_hash'));
    }

    public function test_recovery_key_change_security_email_actions_open_not_me_report_flow(): void
    {
        $user = $this->activeUser(['email' => 'recovery-support-action@example.com']);
        $reportToken = 'mail-report-token';
        $changeRequest = UserRecoveryKeyChangeRequest::query()->create([
            'user_id' => $user->getKey(),
            'new_recovery_key_hash' => Hash::make('PENDING-RECOVERY-KEY'),
            'status' => RecoveryKeyChangeStatus::Activated,
            'report_token_hash' => hash('sha256', $reportToken),
            'report_token_encrypted' => Crypt::encryptString($reportToken),
            'requested_at' => now()->subMinutes(3),
            'activates_at' => now()->subMinute(),
            'activated_at' => now(),
        ]);

        $generatedMail = (new PublicRecoveryKeyGeneratedNotification(now()))->toMail($user);
        $requestedMail = (new PublicRecoveryKeyChangeRequestedNotification($changeRequest, $reportToken))->toMail($user);
        $activatedMail = (new PublicRecoveryKeyChangeActivatedNotification($changeRequest, $reportToken))->toMail($user);

        $this->assertSame(route('account.support.create'), $generatedMail->actionUrl);
        $this->assertSame(
            route('recovery-key.change.report.show', [$changeRequest, $reportToken]),
            $requestedMail->actionUrl,
        );
        $this->assertSame(
            route('recovery-key.change.report.show', [$changeRequest, $reportToken]),
            $activatedMail->actionUrl,
        );
    }

    public function test_recovery_key_change_is_delayed_and_visible_on_dashboard(): void
    {
        Notification::fake();
        config()->set('accounts.recovery_key.change_after_generation_cooldown_seconds', 0);
        config()->set('accounts.recovery_key.change_activation_delay_seconds', 90);
        $user = $this->activeUser([
            'email' => 'pending-change@example.com',
            'recovery_key_hash' => Hash::make('AAAA-BBBB-CCCC-DDDD-EEEE-FFFF'),
            'recovery_key_generated_at' => now()->subDay(),
        ]);
        $this->actingAs($user);

        $component = Livewire::test(SecurityRecoveryKeyForm::class)
            ->call('requestChange')
            ->assertSee('Recovery key change requested.');

        $this->assertMatchesRegularExpression(
            '/^RK1-[A-HJ-NP-Z2-9]{4}(?:-[A-HJ-NP-Z2-9]{4}){5}$/',
            (string) $component->get('generatedRecoveryKey'),
        );

        $component
            ->call('hideGeneratedKey')
            ->assertDontSee('Recovery key change requested.')
            ->assertSet('generatedRecoveryKey', null)
            ->assertSet('statusMessage', null);

        $changeRequest = UserRecoveryKeyChangeRequest::query()->where('user_id', $user->getKey())->firstOrFail();

        $this->assertSame(RecoveryKeyChangeStatus::Pending, $changeRequest->status);
        $this->assertSame('test-v1', $changeRequest->new_recovery_key_lookup_key_id);
        $this->assertMatchesRegularExpression(
            '/^[a-f0-9]{64}$/',
            (string) $changeRequest->new_recovery_key_lookup_digest,
        );
        $requestedAt = $changeRequest->getAttribute('requested_at');
        $activatesAt = $changeRequest->getAttribute('activates_at');

        $this->assertTrue($requestedAt instanceof Carbon);
        $this->assertTrue($activatesAt instanceof Carbon);
        $this->assertTrue($activatesAt->isFuture());
        $this->assertSame(90, (int) $requestedAt->diffInSeconds($activatesAt));
        $this->assertSame(
            $user->getRawOriginal('recovery_key_hash'),
            $user->refresh()->getRawOriginal('recovery_key_hash'),
        );

        $this->get(route('account.dashboard'))
            ->assertOk()
            ->assertSee('Change pending')
            ->assertSee('Will be generated at')
            ->assertSee('UTC');

        Notification::assertSentTo($user, PublicRecoveryKeyChangeRequestedNotification::class);
    }

    public function test_recovery_key_change_is_blocked_until_generation_cooldown_passes(): void
    {
        config()->set('accounts.recovery_key.change_after_generation_cooldown_seconds', 86400);
        $user = $this->activeUser([
            'email' => 'fresh-recovery@example.com',
            'recovery_key_hash' => Hash::make('AAAA-BBBB-CCCC-DDDD-EEEE-FFFF'),
            'recovery_key_generated_at' => now(),
        ]);
        $this->actingAs($user);

        Livewire::test(SecurityRecoveryKeyForm::class)
            ->call('requestChange')
            ->assertSee('You can request a recovery key change after');

        $this->assertSame(0, UserRecoveryKeyChangeRequest::query()->where('user_id', $user->getKey())->count());
    }

    public function test_not_me_action_shows_confirmation_modal_copy(): void
    {
        $user = $this->activeUserWithRecoveryKey();
        $this->pendingRecoveryKeyChange($user);
        $this->actingAs($user);

        Livewire::test(SecurityRecoveryKeyForm::class)
            ->assertSee('This was not me')
            ->assertSee('Report recovery key change?')
            ->assertSee('A security ticket will be created for the administration team.')
            ->assertSee('Yes, create support ticket');
    }

    public function test_not_me_action_creates_recovery_key_change_security_support_ticket(): void
    {
        Notification::fake();
        $user = $this->activeUserWithRecoveryKey();
        $changeRequest = $this->pendingRecoveryKeyChange($user);

        $this->actingAs($user)
            ->post(route('account.security.recovery-key-change.report', $changeRequest))
            ->assertRedirect();

        $ticket = SupportTicket::query()->firstOrFail();

        $this->assertSame(SupportTicketCategoryKey::RecoveryKeyChangeSecurity, $ticket->category);
        $this->assertSame($user->getKey(), $ticket->public_user_id);
        $this->assertSame(SupportTicketPublicAccessMode::AccountUser, $ticket->public_access_mode);
        $this->assertSame($ticket->getKey(), $changeRequest->refresh()->cancellation_support_ticket_id);
        $this->assertStringContainsString(
            'Recovery key change request ID: '.$changeRequest->getKey(),
            (string) $ticket->firstMessage()->first()?->body,
        );
        Notification::assertSentTo(
            $user,
            PublicTicketCreatedNotification::class,
            function (PublicTicketCreatedNotification $notification) use ($user, $ticket): bool {
                return $notification->toMail($user)->actionUrl === route('account.support.show', $ticket);
            },
        );
    }

    public function test_recovery_key_change_email_report_page_creates_security_ticket_for_activated_change(): void
    {
        Notification::fake();
        $user = $this->activeUserWithRecoveryKey();
        $changeRequest = UserRecoveryKeyChangeRequest::query()->create([
            'user_id' => $user->getKey(),
            'new_recovery_key_hash' => Hash::make('ACTIVATED-RECOVERY-KEY'),
            'status' => RecoveryKeyChangeStatus::Activated,
            'requested_at' => now()->subHours(2),
            'activates_at' => now()->subHour(),
            'activated_at' => now()->subHour(),
        ]);

        $this->actingAs($user)
            ->get(route('account.security.recovery-key-change.report.show', $changeRequest))
            ->assertOk()
            ->assertSee('Report Recovery Key Change')
            ->assertSee('This was not me')
            ->assertSee('Activated at');

        $this->actingAs($user)
            ->post(route('account.security.recovery-key-change.report', $changeRequest))
            ->assertRedirect();

        $ticket = SupportTicket::query()->firstOrFail();

        $this->assertSame(SupportTicketCategoryKey::RecoveryKeyChangeSecurity, $ticket->category);
        $this->assertSame($user->getKey(), $ticket->public_user_id);
        $this->assertSame(SupportTicketPublicAccessMode::AccountUser, $ticket->public_access_mode);
        $this->assertSame($ticket->getKey(), $changeRequest->refresh()->cancellation_support_ticket_id);
        $this->assertStringContainsString(
            'this recovery key change is already active',
            (string) $ticket->firstMessage()->first()?->body,
        );
    }

    public function test_recovery_key_change_email_token_report_creates_security_ticket_without_login(): void
    {
        Notification::fake();
        $user = $this->activeUserWithRecoveryKey();
        [$changeRequest, $reportToken] = $this->pendingRecoveryKeyChangeWithReportToken($user);

        $this->get(route('recovery-key.change.report.show', [$changeRequest, $reportToken]))
            ->assertOk()
            ->assertSee('Report Recovery Key Change')
            ->assertSee('This was not me')
            ->assertSee('Scheduled activation at');

        $response = $this->post(route('recovery-key.change.report.store', [$changeRequest, $reportToken]));

        $response->assertRedirect();

        $ticket = SupportTicket::query()->firstOrFail();

        $this->assertSame(SupportTicketCategoryKey::RecoveryKeyChangeSecurity, $ticket->category);
        $this->assertSame($user->getKey(), $ticket->public_user_id);
        $this->assertSame(SupportTicketPublicAccessMode::ExternalSecurityReporter, $ticket->public_access_mode);
        $this->assertSame($ticket->getKey(), $changeRequest->refresh()->cancellation_support_ticket_id);
        $this->get((string) $response->headers->get('Location'))
            ->assertOk()
            ->assertSee($ticket->subject);
        $this->assertGuest();
        Notification::assertNotSentTo($user, PublicTicketCreatedNotification::class);
    }

    public function test_recovery_key_change_email_token_report_redirects_to_existing_guest_ticket(): void
    {
        $user = $this->activeUserWithRecoveryKey();
        [$changeRequest, $reportToken] = $this->pendingRecoveryKeyChangeWithReportToken($user);

        $this->post(route('recovery-key.change.report.store', [$changeRequest, $reportToken]))
            ->assertRedirect();
        $ticket = SupportTicket::query()->firstOrFail();

        $response = $this->get(route('recovery-key.change.report.show', [$changeRequest, $reportToken]));

        $response->assertRedirect();
        $this->assertStringContainsString(
            '/support/thread/'.$ticket->getKey().'/',
            (string) $response->headers->get('Location'),
        );

        $this->assertSame(1, SupportTicket::query()->count());
    }

    public function test_recovery_key_change_email_token_report_creates_new_ticket_when_existing_report_is_closed(): void
    {
        Notification::fake();
        $user = $this->activeUserWithRecoveryKey();
        [$changeRequest, $reportToken] = $this->pendingRecoveryKeyChangeWithReportToken($user);

        $this->post(route('recovery-key.change.report.store', [$changeRequest, $reportToken]))
            ->assertRedirect();
        $closedTicket = SupportTicket::query()->firstOrFail();
        $closedTicket->forceFill([
            'status' => SupportTicketStatus::Closed,
            'closed_at' => now(),
        ])->save();
        $changeRequest->forceFill([
            'status' => RecoveryKeyChangeStatus::Activated,
            'activated_at' => now(),
        ])->save();

        $this->get(route('recovery-key.change.report.show', [$changeRequest, $reportToken]))
            ->assertOk()
            ->assertSee('Report Recovery Key Change')
            ->assertSee('Activated at');

        $response = $this->post(route('recovery-key.change.report.store', [$changeRequest, $reportToken]));

        $response->assertRedirect();

        $newTicket = SupportTicket::query()
            ->whereKeyNot($closedTicket->getKey())
            ->firstOrFail();

        $this->assertSame(2, SupportTicket::query()->count());
        $this->assertSame($newTicket->getKey(), $changeRequest->refresh()->cancellation_support_ticket_id);
        $this->assertStringContainsString(
            '/support/thread/'.$newTicket->getKey().'/',
            (string) $response->headers->get('Location'),
        );
    }

    public function test_recovery_key_change_email_token_report_rejects_invalid_token(): void
    {
        $user = $this->activeUserWithRecoveryKey();
        [$changeRequest] = $this->pendingRecoveryKeyChangeWithReportToken($user);

        $this->get(route('recovery-key.change.report.show', [$changeRequest, 'wrong-token']))
            ->assertNotFound();
        $this->post(route('recovery-key.change.report.store', [$changeRequest, 'wrong-token']))
            ->assertNotFound();

        $this->assertSame(0, SupportTicket::query()->count());
    }

    public function test_recovery_key_change_email_report_detaches_suspended_session(): void
    {
        $user = $this->activeUserWithRecoveryKey();
        [$changeRequest, $reportToken] = $this->pendingRecoveryKeyChangeWithReportToken($user);

        $this->actingAs($user);
        $user->forceFill(['status' => PublicUserStatus::Suspended])->save();

        $this->get(route('recovery-key.change.report.show', [$changeRequest, $reportToken]))
            ->assertOk()
            ->assertSee('Report Recovery Key Change')
            ->assertSessionMissing('error');

        $this->assertGuest();

        $this->actingAs($user)
            ->post(route('recovery-key.change.report.store', [$changeRequest, $reportToken]))
            ->assertRedirect();

        $ticket = SupportTicket::query()->firstOrFail();

        $this->assertGuest();
        $this->assertSame(SupportTicketPublicAccessMode::ExternalSecurityReporter, $ticket->public_access_mode);
    }

    public function test_repeated_not_me_action_redirects_to_existing_security_ticket(): void
    {
        $user = $this->activeUserWithRecoveryKey();
        $changeRequest = $this->pendingRecoveryKeyChange($user);

        $this->actingAs($user)
            ->post(route('account.security.recovery-key-change.report', $changeRequest))
            ->assertRedirect();

        $ticket = SupportTicket::query()->firstOrFail();
        $changeRequest->refresh()->forceFill([
            'status' => RecoveryKeyChangeStatus::Cancelled,
            'cancelled_at' => now(),
        ])->save();

        $this->actingAs($user)
            ->post(route('account.security.recovery-key-change.report', $changeRequest))
            ->assertRedirect(route('account.support.show', $ticket));

        $this->assertSame(1, SupportTicket::query()->count());
    }

    public function test_open_not_me_ticket_link_is_visible_for_pending_recovery_key_change(): void
    {
        $user = $this->activeUserWithRecoveryKey();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'category' => SupportTicketCategoryKey::RecoveryKeyChangeSecurity,
            'status' => SupportTicketStatus::WaitingAdmin,
        ]);
        $this->pendingRecoveryKeyChange($user, [
            'cancellation_support_ticket_id' => $ticket->getKey(),
        ]);
        $this->actingAs($user);

        Livewire::test(SecurityRecoveryKeyForm::class)
            ->assertSee('View existing security ticket')
            ->assertSee(route('account.support.show', $ticket), false);
    }

    public function test_resolved_not_me_ticket_link_is_hidden_for_pending_recovery_key_change(): void
    {
        $user = $this->activeUserWithRecoveryKey();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'category' => SupportTicketCategoryKey::RecoveryKeyChangeSecurity,
            'status' => SupportTicketStatus::Resolved,
        ]);
        $this->pendingRecoveryKeyChange($user, [
            'cancellation_support_ticket_id' => $ticket->getKey(),
        ]);
        $this->actingAs($user);

        Livewire::test(SecurityRecoveryKeyForm::class)
            ->assertSee('Recovery key change pending')
            ->assertDontSee('View existing security ticket')
            ->assertDontSee(route('account.support.show', $ticket), false)
            ->assertDontSee('This was not me');
    }

    public function test_due_pending_recovery_key_change_is_activated_by_batch(): void
    {
        Notification::fake();
        $user = $this->activeUserWithRecoveryKey();
        $oldHash = (string) $user->getRawOriginal('recovery_key_hash');
        $changeRequest = $this->pendingRecoveryKeyChange($user, [
            'activates_at' => now()->subMinute(),
        ]);

        $summary = $this->app->make(ActivatePendingPublicUserRecoveryKeyChanges::class)->activateBatch();

        $this->assertSame(1, $summary['activated']);
        $this->assertNotSame($oldHash, $user->refresh()->getRawOriginal('recovery_key_hash'));
        $this->assertSame(
            $changeRequest->getRawOriginal('new_recovery_key_lookup_digest'),
            $user->getRawOriginal('recovery_key_lookup_digest'),
        );
        $this->assertSame(RecoveryKeyChangeStatus::Activated, $changeRequest->refresh()->status);
        Notification::assertSentTo($user, PublicRecoveryKeyChangeActivatedNotification::class);
    }

    public function test_cancelled_pending_recovery_key_change_is_not_activated(): void
    {
        Notification::fake();
        $admin = AdminUser::factory()->create(['status' => AdminUserStatus::Active]);
        $user = $this->activeUserWithRecoveryKey();
        $oldHash = (string) $user->getRawOriginal('recovery_key_hash');
        $changeRequest = $this->pendingRecoveryKeyChange($user, [
            'activates_at' => now()->subMinute(),
            'status' => RecoveryKeyChangeStatus::Cancelled,
            'cancelled_at' => now()->subMinute(),
            'cancelled_by_admin_user_id' => $admin->getKey(),
        ]);

        $summary = $this->app->make(ActivatePendingPublicUserRecoveryKeyChanges::class)->activateBatch();

        $this->assertSame(0, $summary['activated']);
        $this->assertSame($oldHash, $user->refresh()->getRawOriginal('recovery_key_hash'));
        $this->assertSame(RecoveryKeyChangeStatus::Cancelled, $changeRequest->refresh()->status);
        Notification::assertNotSentTo($user, PublicRecoveryKeyChangeActivatedNotification::class);
    }

    public function test_admin_can_stop_pending_recovery_key_change(): void
    {
        Notification::fake();
        $admin = AdminUser::factory()->create(['status' => AdminUserStatus::Active]);
        $user = $this->activeUserWithRecoveryKey();
        $changeRequest = $this->pendingRecoveryKeyChange($user);

        $cancelled = app(CancelPendingPublicUserRecoveryKeyChange::class)
            ->cancel($admin, $changeRequest);

        $this->assertSame(RecoveryKeyChangeStatus::Cancelled, $cancelled->status);
        $this->assertSame($admin->getKey(), $cancelled->cancelled_by_admin_user_id);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $admin->getKey(),
            'activity_type' => AdminUserActivityType::PublicUserRecoveryKeyChangeCancelled->value,
        ]);
        Notification::assertSentTo($user, PublicRecoveryKeyChangeCancelledNotification::class);
    }

    /**
     * Create a verified active public user with a known password.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function activeUser(array $overrides = []): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'password' => Hash::make('CurrentPassword123!'),
            'status' => PublicUserStatus::Active,
            ...$overrides,
        ]);
    }

    private function activeUserWithRecoveryKey(): User
    {
        $recoveryKey = 'RK1-AAAA-BBBB-CCCC-DDDD-EEEE-FFFF';
        $lookup = app(RecoveryKeyLookupDigester::class)->current($recoveryKey);

        return $this->activeUser([
            'recovery_key_hash' => Hash::make($recoveryKey),
            'recovery_key_lookup_key_id' => $lookup->keyId,
            'recovery_key_lookup_digest' => $lookup->digest,
            'recovery_key_generated_at' => now()->subDay(),
        ]);
    }

    /**
     * Create a pending delayed recovery-key change for a public user.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function pendingRecoveryKeyChange(User $user, array $overrides = []): UserRecoveryKeyChangeRequest
    {
        $pendingKey = 'RK1-BBBB-CCCC-DDDD-EEEE-FFFF-GGGG';
        $lookup = app(RecoveryKeyLookupDigester::class)->current($pendingKey);

        return UserRecoveryKeyChangeRequest::query()->create([
            'user_id' => $user->getKey(),
            'new_recovery_key_hash' => Hash::make($pendingKey),
            'new_recovery_key_lookup_key_id' => $lookup->keyId,
            'new_recovery_key_lookup_digest' => $lookup->digest,
            'status' => RecoveryKeyChangeStatus::Pending,
            'requested_at' => now(),
            'activates_at' => now()->addDay(),
            ...$overrides,
        ]);
    }

    /**
     * Create a pending delayed recovery-key change with a guest-safe report token.
     *
     * @return array{0: UserRecoveryKeyChangeRequest, 1: string}
     */
    private function pendingRecoveryKeyChangeWithReportToken(User $user): array
    {
        $token = Str::random(64);

        return [
            $this->pendingRecoveryKeyChange($user, [
                'report_token_hash' => hash('sha256', $token),
                'report_token_encrypted' => Crypt::encryptString($token),
            ]),
            $token,
        ];
    }
}
