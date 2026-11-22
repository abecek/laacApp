<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Application\Support\ChangeSupportTicketStatus;
use App\Application\Support\Data\ReplyToSupportTicketData;
use App\Application\Support\Notifications\GuestSupportTicketAdminReplyNotification;
use App\Application\Support\Notifications\GuestSupportTicketStatusChangedNotification;
use App\Application\Support\Notifications\PublicUserSupportTicketAdminReplyNotification;
use App\Application\Support\Notifications\PublicUserSupportTicketStatusChangedNotification;
use App\Application\Support\ReplyToSupportTicket;
use App\Application\Support\SupportGuestThreadAccessManager;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketEmailDeliveryStatus;
use App\Domain\Support\SupportTicketPublicAccessMode;
use App\Domain\Support\SupportTicketStatus;
use App\Livewire\Public\Support\AccountSupportTicketList;
use App\Livewire\Public\Support\AccountSupportTicketThread;
use App\Livewire\Public\Support\GuestSupportTicketThread;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class AccountSupportTicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_support_index_has_back_link_to_account_dashboard(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('account.support.index'))
            ->assertOk()
            ->assertSee('Back')
            ->assertSee(route('account.dashboard'), false)
            ->assertSee(route('account.support.create'), false);
    }

    public function test_account_support_create_page_renders_authenticated_ticket_form(): void
    {
        $this->withoutVite();
        $user = User::factory()->create([
            'email' => 'account-create-support@example.com',
        ]);

        $this->actingAs($user)
            ->get(route('account.support.create'))
            ->assertOk()
            ->assertSee('Create Support Ticket')
            ->assertSee('account-create-support@example.com')
            ->assertSee('Screenshots')
            ->assertSeeInOrder(['Screenshots', 'Back', 'Create Ticket'])
            ->assertSee(route('account.support.index'), false);
    }

    public function test_authenticated_user_can_list_view_and_reply_to_own_support_ticket_thread(): void
    {
        $user = User::factory()->create();
        $admin = AdminUser::factory()->create([
            'nickname' => 'SupportOne',
        ]);
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'subject' => 'Broken quest state',
            'status' => SupportTicketStatus::WaitingUser,
            'assigned_admin_user_id' => $admin->getKey(),
        ]);

        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'public_user',
            'author_public_user_id' => $user->getKey(),
            'author_admin_user_id' => null,
            'body' => 'The quest NPC did not react.',
            'is_internal_note' => false,
        ]);
        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'admin_user',
            'author_public_user_id' => null,
            'author_admin_user_id' => $admin->getKey(),
            'body' => 'Can you share the exact coordinates?',
            'is_internal_note' => false,
        ]);
        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'admin_user',
            'author_public_user_id' => null,
            'author_admin_user_id' => $admin->getKey(),
            'body' => 'Internal triage note',
            'is_internal_note' => true,
        ]);

        $this->actingAs($user);

        Livewire::test(AccountSupportTicketList::class)
            ->assertOk()
            ->assertSee($ticket->subject);

        $this->get(route('account.support.show', $ticket))
            ->assertOk()
            ->assertSee($ticket->subject);

        /** @var Testable $thread */
        $thread = Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()]);

        $thread
            ->assertOk()
            ->assertSee('The quest NPC did not react.')
            ->assertSee('Can you share the exact coordinates?')
            ->assertSee('SupportOne')
            ->assertDontSee('Internal triage note');

        $thread
            ->set('replyBody', 'Coordinates are 123, 456, 7.')
            ->call('reply')
            ->assertHasNoErrors()
            ->assertSet('statusMessage', 'Reply added.')
            ->assertSee('Waiting Admin');

        $ticket->refresh();

        $this->assertSame(SupportTicketStatus::WaitingAdmin, $ticket->status);
        $this->assertNotNull($ticket->last_public_reply_at);
        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'public_user',
            'body' => 'Coordinates are 123, 456, 7.',
            'is_internal_note' => false,
        ]);
    }

    public function test_authenticated_user_support_ticket_list_is_paginated(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        collect(range(1, 6))->each(
            fn (int $index): SupportTicket => SupportTicket::factory()->create([
                'public_user_id' => $user->getKey(),
                'subject' => "Support Ticket {$index}",
                'last_activity_at' => now()->subMinutes(10 - $index),
                'created_at' => now()->subMinutes(10 - $index),
            ]),
        );
        SupportTicket::factory()->create([
            'public_user_id' => $otherUser->getKey(),
            'subject' => 'Other User Ticket',
            'last_activity_at' => now(),
        ]);

        $this->actingAs($user);

        Livewire::test(AccountSupportTicketList::class)
            ->assertSee('Support Ticket 6')
            ->assertDontSee('Support Ticket 1')
            ->assertDontSee('Other User Ticket')
            ->call('setPage', 2, 'support_tickets_page')
            ->assertSee('Support Ticket 1')
            ->assertDontSee('Other User Ticket');
    }

    public function test_account_support_does_not_expose_external_security_report_tickets(): void
    {
        $user = User::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'public_access_mode' => SupportTicketPublicAccessMode::ExternalSecurityReporter,
            'category' => SupportTicketCategoryKey::RecoveryKeyEmailChangeSecurity,
            'contact_email' => 'previous-owner@example.com',
            'subject' => 'External recovery email report',
            'status' => SupportTicketStatus::WaitingAdmin,
        ]);
        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => SupportMessageAuthorType::ExternalSecurityReporter,
            'author_public_user_id' => null,
            'author_admin_user_id' => null,
            'body' => 'This was not me.',
            'is_internal_note' => false,
        ]);
        $rawToken = app(SupportGuestThreadAccessManager::class)->issueExternalAccessForTicket($ticket)->rawToken;

        $this->actingAs($user);

        Livewire::test(AccountSupportTicketList::class)
            ->assertDontSee($ticket->subject);

        $this->get(route('account.support.show', $ticket))
            ->assertNotFound();

        $this->get(route('support.thread.show', [
            'ticket' => $ticket,
            'token' => $rawToken,
        ]))
            ->assertOk()
            ->assertSee($ticket->subject);
    }

    public function test_admin_reply_to_external_security_report_uses_guest_thread_notification(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $admin = AdminUser::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'public_access_mode' => SupportTicketPublicAccessMode::ExternalSecurityReporter,
            'category' => SupportTicketCategoryKey::RecoveryKeyChangeSecurity,
            'contact_email' => 'security-reporter@example.com',
            'status' => SupportTicketStatus::WaitingAdmin,
        ]);

        app(ReplyToSupportTicket::class)->reply(new ReplyToSupportTicketData(
            ticket: $ticket,
            body: 'We are reviewing this report.',
            adminUser: $admin,
        ));

        Notification::assertNotSentTo($user, PublicUserSupportTicketAdminReplyNotification::class);
        Notification::assertSentOnDemand(
            GuestSupportTicketAdminReplyNotification::class,
            function (
                GuestSupportTicketAdminReplyNotification $notification,
                array $channels,
                object $notifiable,
            ) use ($ticket): bool {
                $mail = $notification->toMail($notifiable);

                return $channels === ['mail']
                    && method_exists($notifiable, 'routeNotificationFor')
                    && $notifiable->routeNotificationFor('mail') === 'security-reporter@example.com'
                    && is_string($mail->actionUrl)
                    && str_contains($mail->actionUrl, '/support/thread/'.$ticket->getKey().'/');
            },
        );
    }

    public function test_authenticated_user_cannot_reply_to_rejected_ticket(): void
    {
        $user = User::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'status' => SupportTicketStatus::Rejected,
        ]);

        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'admin_user',
            'author_public_user_id' => null,
            'author_admin_user_id' => AdminUser::factory()->create()->getKey(),
            'body' => 'This ticket was rejected.',
            'is_internal_note' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->assertDontSee('Add Reply')
            ->assertSee('You cannot reply to this support ticket anymore because its status is Rejected.');
    }

    public function test_authenticated_user_can_edit_last_message_within_configured_window(): void
    {
        config()->set('support.public_thread.public_message_edit_window_seconds', 600);

        $user = User::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'status' => SupportTicketStatus::WaitingAdmin,
        ]);
        $message = SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'public_user',
            'author_public_user_id' => $user->getKey(),
            'body' => 'Original body',
            'is_internal_note' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->assertSee('Edit my last reply')
            ->call('startEditingLastMessage', $message->getKey())
            ->set('editingBody', 'Edited body')
            ->call('saveEdit')
            ->assertSet('statusMessage', 'Support message updated.');

        $this->assertDatabaseHas('support_ticket_messages', [
            'id' => $message->getKey(),
            'body' => 'Edited body',
        ]);
        $this->assertNotNull($message->refresh()->edited_at);
    }

    public function test_authenticated_user_cannot_edit_last_message_after_configured_window_expires(): void
    {
        config()->set('support.public_thread.public_message_edit_window_seconds', 180);

        $user = User::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'status' => SupportTicketStatus::WaitingAdmin,
        ]);
        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'public_user',
            'author_public_user_id' => $user->getKey(),
            'body' => 'Expired public body',
            'is_internal_note' => false,
            'created_at' => now()->subSeconds(181),
        ]);

        $this->actingAs($user);

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->assertDontSee('Edit my last reply');
    }

    public function test_guest_thread_token_grants_access_and_guest_can_reply(): void
    {
        config()->set('support.public_thread.guest_access_token_ttl_minutes', 120);

        $ticket = SupportTicket::factory()->guest()->create([
            'contact_email' => 'guest-thread@example.com',
            'contact_email_hash' => hash('sha256', 'guest-thread@example.com'),
            'status' => SupportTicketStatus::WaitingUser,
        ]);
        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'guest',
            'author_public_user_id' => null,
            'author_admin_user_id' => null,
            'body' => 'Guest original message',
            'is_internal_note' => false,
        ]);

        $guestLink = app(SupportGuestThreadAccessManager::class)->issueForTicket($ticket);

        $this->get(route('support.thread.show', ['ticket' => $ticket, 'token' => $guestLink->rawToken]))
            ->assertOk()
            ->assertSee($ticket->subject)
            ->assertDontSee('Edit my last reply');
        $this->get(route('support.thread.show', ['ticket' => $ticket, 'token' => $guestLink->rawToken]))
            ->assertOk()
            ->assertSee($ticket->subject);

        Livewire::test(GuestSupportTicketThread::class, [
            'ticketId' => $ticket->getKey(),
            'threadToken' => $guestLink->rawToken,
        ])
            ->set('replyBody', 'Guest follow-up reply')
            ->call('reply')
            ->assertSet('statusMessage', 'Reply added.');

        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'guest',
            'body' => 'Guest follow-up reply',
        ]);
        $this->assertNull($guestLink->token->refresh()->used_at);
    }

    public function test_guest_thread_detaches_suspended_session_and_remains_replyable(): void
    {
        $user = User::factory()->create();
        $ticket = SupportTicket::factory()->guest()->create([
            'contact_email' => 'suspended-session-thread@example.com',
            'contact_email_hash' => hash('sha256', 'suspended-session-thread@example.com'),
            'status' => SupportTicketStatus::WaitingUser,
        ]);
        $guestLink = app(SupportGuestThreadAccessManager::class)->issueForTicket($ticket);

        $this->actingAs($user);
        $user->forceFill(['status' => PublicUserStatus::Suspended])->save();

        $this->get(route('support.thread.show', ['ticket' => $ticket, 'token' => $guestLink->rawToken]))
            ->assertOk()
            ->assertSee($ticket->subject)
            ->assertSessionMissing('error');

        $this->assertGuest();

        Livewire::test(GuestSupportTicketThread::class, [
            'ticketId' => $ticket->getKey(),
            'threadToken' => $guestLink->rawToken,
        ])
            ->set('replyBody', 'Reply after the suspended session was detached.')
            ->call('reply')
            ->assertSet('statusMessage', 'Reply added.');
    }

    public function test_guest_thread_does_not_detach_active_session(): void
    {
        $user = User::factory()->create();
        $ticket = SupportTicket::factory()->guest()->create([
            'contact_email' => 'active-session-thread@example.com',
            'contact_email_hash' => hash('sha256', 'active-session-thread@example.com'),
        ]);
        $guestLink = app(SupportGuestThreadAccessManager::class)->issueForTicket($ticket);

        $this->actingAs($user)
            ->get(route('support.thread.show', ['ticket' => $ticket, 'token' => $guestLink->rawToken]))
            ->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    public function test_guest_thread_token_is_rejected_after_ttl_expires(): void
    {
        config()->set('support.public_thread.guest_access_token_ttl_minutes', 120);

        $ticket = SupportTicket::factory()->guest()->create([
            'contact_email' => 'guest-expired@example.com',
            'contact_email_hash' => hash('sha256', 'guest-expired@example.com'),
            'status' => SupportTicketStatus::WaitingUser,
        ]);
        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'guest',
            'author_public_user_id' => null,
            'author_admin_user_id' => null,
            'body' => 'Guest original message',
            'is_internal_note' => false,
        ]);

        $guestLink = app(SupportGuestThreadAccessManager::class)->issueForTicket($ticket);

        $this->travel(121)->minutes();

        $this->get(route('support.thread.show', ['ticket' => $ticket, 'token' => $guestLink->rawToken]))
            ->assertNotFound()
            ->assertSee('Support Thread Link Unavailable')
            ->assertSee('This support thread link is invalid or has expired.')
            ->assertSee('Back to support')
            ->assertDontSee($ticket->subject)
            ->assertDontSee('Guest original message');
    }

    public function test_invalid_and_revoked_guest_thread_tokens_show_the_same_neutral_page(): void
    {
        $ticket = SupportTicket::factory()->guest()->create([
            'contact_email' => 'invalid-thread@example.com',
            'contact_email_hash' => hash('sha256', 'invalid-thread@example.com'),
            'subject' => 'Sensitive support subject',
        ]);
        $guestLink = app(SupportGuestThreadAccessManager::class)->issueForTicket($ticket);

        $this->get(route('support.thread.show', ['ticket' => $ticket, 'token' => 'wrong-token']))
            ->assertNotFound()
            ->assertSee('This support thread link is invalid or has expired.')
            ->assertDontSee('Sensitive support subject')
            ->assertDontSee('invalid-thread@example.com');

        $guestLink->token->forceFill(['revoked_at' => now()])->save();

        $this->get(route('support.thread.show', ['ticket' => $ticket, 'token' => $guestLink->rawToken]))
            ->assertNotFound()
            ->assertSee('This support thread link is invalid or has expired.')
            ->assertDontSee('Sensitive support subject')
            ->assertDontSee('invalid-thread@example.com');
    }

    public function test_guest_cannot_reply_to_rejected_ticket(): void
    {
        $ticket = SupportTicket::factory()->guest()->create([
            'contact_email' => 'guest-rejected@example.com',
            'contact_email_hash' => hash('sha256', 'guest-rejected@example.com'),
            'status' => SupportTicketStatus::Rejected,
        ]);
        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'admin_user',
            'author_public_user_id' => null,
            'author_admin_user_id' => AdminUser::factory()->create()->getKey(),
            'body' => 'This ticket was rejected.',
            'is_internal_note' => false,
        ]);

        $guestLink = app(SupportGuestThreadAccessManager::class)->issueForTicket($ticket);

        Livewire::test(GuestSupportTicketThread::class, [
            'ticketId' => $ticket->getKey(),
            'threadToken' => $guestLink->rawToken,
        ])
            ->assertDontSee('Add Reply')
            ->assertSee('You cannot reply to this support ticket anymore because its status is Rejected.');
    }

    public function test_admin_reply_and_terminal_status_change_send_public_user_notifications(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $admin = AdminUser::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'status' => SupportTicketStatus::WaitingAdmin,
        ]);

        app(ReplyToSupportTicket::class)->reply(new ReplyToSupportTicketData(
            ticket: $ticket,
            body: 'Admin reply for notification test.',
            adminUser: $admin,
        ));

        Notification::assertSentTo($user, PublicUserSupportTicketAdminReplyNotification::class);
        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'admin_user',
            'body' => 'Admin reply for notification test.',
            'email_delivery_status' => SupportTicketEmailDeliveryStatus::Sent->value,
        ]);

        app(ChangeSupportTicketStatus::class)->change(
            $admin,
            $ticket->refresh(),
            SupportTicketStatus::Resolved->value,
            (string) $ticket->getRawOriginal('category'),
            null,
        );

        Notification::assertSentTo($user, PublicUserSupportTicketStatusChangedNotification::class);
    }

    public function test_support_ticket_notification_actions_use_matching_thread_routes(): void
    {
        $user = User::factory()->create();
        $publicTicket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
        ]);
        $guestTicket = SupportTicket::factory()->guest()->create([
            'contact_email' => 'guest-mail-link@example.com',
            'contact_email_hash' => hash('sha256', 'guest-mail-link@example.com'),
        ]);

        $publicReplyMail = (new PublicUserSupportTicketAdminReplyNotification($publicTicket))->toMail($user);
        $publicStatusMail = (new PublicUserSupportTicketStatusChangedNotification($publicTicket))->toMail($user);
        $guestReplyMail = (new GuestSupportTicketAdminReplyNotification(
            $guestTicket,
            'guest-thread-token',
            now()->addHour(),
        ))->toMail((object) []);
        $guestStatusMail = (new GuestSupportTicketStatusChangedNotification(
            $guestTicket,
            'guest-thread-token',
            now()->addHour(),
        ))->toMail((object) []);

        $this->assertSame(route('account.support.show', $publicTicket), $publicReplyMail->actionUrl);
        $this->assertSame(route('account.support.show', $publicTicket), $publicStatusMail->actionUrl);
        $this->assertSame(
            route('support.thread.show', ['ticket' => $guestTicket, 'token' => 'guest-thread-token']),
            $guestReplyMail->actionUrl,
        );
        $this->assertSame(
            route('support.thread.show', ['ticket' => $guestTicket, 'token' => 'guest-thread-token']),
            $guestStatusMail->actionUrl,
        );
    }

    public function test_authenticated_user_can_reply_with_attachment_and_preview_it_in_thread(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'status' => SupportTicketStatus::WaitingUser,
        ]);

        $this->actingAs($user);

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->set('replyBody', 'Sharing a screenshot from the issue.')
            ->set('attachmentFiles', [
                UploadedFile::fake()->image('quest.png'),
            ])
            ->call('reply')
            ->assertHasNoErrors()
            ->assertSet('statusMessage', 'Reply added.');

        $attachment = SupportTicketAttachment::query()->firstOrFail();

        Storage::disk('local')->assertExists($attachment->path);

        $this->get(route('account.support.show', $ticket))
            ->assertOk()
            ->assertSee('quest.png')
            ->assertSee(route('account.support.attachments.preview', ['attachment' => $attachment->getKey()]), false);

        $this->get(route('account.support.attachments.preview', ['attachment' => $attachment->getKey()]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_authenticated_user_thread_can_hide_admin_nickname_via_support_config(): void
    {
        config()->set('support.public_thread.show_admin_nickname', false);

        $user = User::factory()->create();
        $admin = AdminUser::factory()->create([
            'nickname' => 'HiddenSupportName',
        ]);
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
        ]);

        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'admin_user',
            'author_public_user_id' => null,
            'author_admin_user_id' => $admin->getKey(),
            'body' => 'We are reviewing your report.',
            'is_internal_note' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->assertOk()
            ->assertSee('Support staff')
            ->assertDontSee('HiddenSupportName');
    }

    public function test_authenticated_user_cannot_open_another_users_ticket(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $owner->getKey(),
        ]);

        $this->actingAs($otherUser);

        $this->get(route('account.support.show', $ticket))
            ->assertNotFound();
    }

    public function test_authenticated_user_cannot_preview_attachment_from_another_users_ticket(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $owner->getKey(),
        ]);
        $message = SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'public_user',
            'author_public_user_id' => $owner->getKey(),
            'is_internal_note' => false,
        ]);

        Storage::disk('local')->put('support/attachments/'.$ticket->getKey().'/preview.png', 'fake-image-content');

        $attachment = SupportTicketAttachment::query()->create([
            'support_ticket_id' => $ticket->getKey(),
            'support_ticket_message_id' => $message->getKey(),
            'uploaded_by_public_user_id' => $owner->getKey(),
            'path' => 'support/attachments/'.$ticket->getKey().'/preview.png',
            'original_name' => 'preview.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen('fake-image-content'),
        ]);

        $this->actingAs($otherUser);

        $this->get(route('account.support.attachments.preview', ['attachment' => $attachment->getKey()]))
            ->assertNotFound();
    }

    public function test_retained_attachment_preview_is_not_available_to_owner_or_guest(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $accountTicket = SupportTicket::factory()->create([
            'public_user_id' => $owner->getKey(),
        ]);
        $accountMessage = SupportTicketMessage::factory()->create([
            'support_ticket_id' => $accountTicket->getKey(),
            'author_type' => 'public_user',
            'author_public_user_id' => $owner->getKey(),
            'is_internal_note' => false,
        ]);

        Storage::disk('local')->put('support/attachments/account-retained.png', $this->tinyPngContents());

        $accountAttachment = SupportTicketAttachment::factory()->create([
            'support_ticket_id' => $accountTicket->getKey(),
            'support_ticket_message_id' => $accountMessage->getKey(),
            'uploaded_by_public_user_id' => $owner->getKey(),
            'path' => 'support/attachments/account-retained.png',
            'original_name' => 'account-retained.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($this->tinyPngContents()),
            'retention_removed_at' => now(),
            'retention_mode' => 'delete',
        ]);

        $this->actingAs($owner);

        $this->get(route('account.support.attachments.preview', ['attachment' => $accountAttachment->getKey()]))
            ->assertNotFound();

        auth()->logout();

        $guestTicket = SupportTicket::factory()->create([
            'public_user_id' => null,
            'contact_email' => 'guest-retained@example.com',
            'contact_email_hash' => hash('sha256', 'guest-retained@example.com'),
        ]);
        $guestMessage = SupportTicketMessage::factory()->create([
            'support_ticket_id' => $guestTicket->getKey(),
            'author_type' => 'guest',
            'is_internal_note' => false,
        ]);

        Storage::disk('local')->put('support/attachments/guest-retained.png', $this->tinyPngContents());

        $guestAttachment = SupportTicketAttachment::factory()->create([
            'support_ticket_id' => $guestTicket->getKey(),
            'support_ticket_message_id' => $guestMessage->getKey(),
            'path' => 'support/attachments/guest-retained.png',
            'original_name' => 'guest-retained.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($this->tinyPngContents()),
            'retention_removed_at' => now(),
            'retention_mode' => 'archive',
            'archived_path' => 'support/attachments-archive/guest-retained.png',
        ]);
        $guestLink = app(SupportGuestThreadAccessManager::class)->issueForTicket($guestTicket);

        $this->get(route('support.thread.attachments.preview', [
            'ticket' => $guestTicket->getKey(),
            'token' => $guestLink->rawToken,
            'attachment' => $guestAttachment->getKey(),
        ]))->assertNotFound();
    }

    public function test_authenticated_user_reply_rate_limit_blocks_second_reply(): void
    {
        config()->set('support.tickets.rate_limit_max_attempts', 1);
        config()->set('support.tickets.rate_limit_decay_seconds', 900);

        $user = User::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'status' => SupportTicketStatus::WaitingUser,
        ]);

        $this->actingAs($user);

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->set('replyBody', 'First reply should succeed.')
            ->call('reply')
            ->assertHasNoErrors();

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->set('replyBody', 'Second reply should be rate limited.')
            ->call('reply')
            ->assertSet('errorMessage', 'Please wait before sending another support reply.');

        $this->assertDatabaseCount('support_ticket_messages', 1);
    }

    public function test_admin_reply_resets_public_reply_rate_limit(): void
    {
        config()->set('support.tickets.rate_limit_max_attempts', 1);
        config()->set('support.tickets.rate_limit_decay_seconds', 900);

        $user = User::factory()->create();
        $admin = AdminUser::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'status' => SupportTicketStatus::WaitingUser,
        ]);

        $this->actingAs($user);

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->set('replyBody', 'First reply should succeed.')
            ->call('reply')
            ->assertHasNoErrors();

        app(ReplyToSupportTicket::class)->reply(
            new ReplyToSupportTicketData(
                ticket: $ticket->refresh()->load('publicUser'),
                body: 'Admin replied and should reset the public reply limiter.',
                adminUser: $admin,
            ),
        );

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->set('replyBody', 'Reply after admin message should be allowed again.')
            ->call('reply')
            ->assertHasNoErrors()
            ->assertSet('statusMessage', 'Reply added.');
    }

    public function test_authenticated_user_cannot_exceed_consecutive_reply_limit(): void
    {
        config()->set('support.public_thread.max_consecutive_public_replies', 3);

        $user = User::factory()->create();
        $admin = AdminUser::factory()->create([
            'nickname' => 'SupportReset',
        ]);
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'status' => SupportTicketStatus::WaitingUser,
        ]);

        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'admin_user',
            'author_public_user_id' => null,
            'author_admin_user_id' => $admin->getKey(),
            'body' => 'Please provide more details.',
            'is_internal_note' => false,
        ]);

        SupportTicketMessage::factory()->count(3)->sequence(
            ['body' => 'First follow-up'],
            ['body' => 'Second follow-up'],
            ['body' => 'Third follow-up'],
        )->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'public_user',
            'author_public_user_id' => $user->getKey(),
            'author_admin_user_id' => null,
            'is_internal_note' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->set('replyBody', 'Fourth follow-up should be blocked.')
            ->call('reply')
            ->assertHasErrors(['reply'])
            ->assertSee(
                'Please wait for a support reply before sending more messages. '.
                'The limit is 3 consecutive replies.'
            );

        $this->assertDatabaseMissing('support_ticket_messages', [
            'support_ticket_id' => $ticket->getKey(),
            'body' => 'Fourth follow-up should be blocked.',
        ]);

        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'admin_user',
            'author_public_user_id' => null,
            'author_admin_user_id' => $admin->getKey(),
            'body' => 'Admin replied in between.',
            'is_internal_note' => false,
        ]);

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->set('replyBody', 'Now a new reply should be allowed.')
            ->call('reply')
            ->assertHasNoErrors()
            ->assertSet('statusMessage', 'Reply added.');

        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->getKey(),
            'body' => 'Now a new reply should be allowed.',
            'author_type' => 'public_user',
        ]);
    }

    public function test_authenticated_user_can_reply_when_last_non_internal_message_is_from_admin(): void
    {
        config()->set('support.tickets.rate_limit_max_attempts', 5);
        config()->set('support.tickets.rate_limit_decay_seconds', 900);
        config()->set('support.public_thread.max_consecutive_public_replies', 3);

        $user = User::factory()->create();
        $admin = AdminUser::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'status' => SupportTicketStatus::WaitingUser,
        ]);

        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'public_user',
            'author_public_user_id' => $user->getKey(),
            'author_admin_user_id' => null,
            'body' => 'First public message.',
            'is_internal_note' => false,
        ]);
        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'public_user',
            'author_public_user_id' => $user->getKey(),
            'author_admin_user_id' => null,
            'body' => 'Second public message.',
            'is_internal_note' => false,
        ]);
        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'admin_user',
            'author_public_user_id' => null,
            'author_admin_user_id' => $admin->getKey(),
            'body' => 'Admin reset message.',
            'is_internal_note' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(AccountSupportTicketThread::class, ['ticketId' => $ticket->getKey()])
            ->set('replyBody', 'Reply after last admin message should be allowed.')
            ->call('reply')
            ->assertHasNoErrors()
            ->assertSet('statusMessage', 'Reply added.');

        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->getKey(),
            'body' => 'Reply after last admin message should be allowed.',
            'author_type' => 'public_user',
        ]);
    }

    private function tinyPngContents(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=',
            true,
        );
    }
}
