<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Application\Support\Data\ReplyToSupportTicketData;
use App\Application\Support\ReplyToSupportTicket;
use App\Domain\Support\SupportTicketStatus;
use App\Livewire\Public\Support\AccountSupportTicketList;
use App\Livewire\Public\Support\AccountSupportTicketThread;
use App\Models\AdminUser;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class AccountSupportTicketTest extends TestCase
{
    use RefreshDatabase;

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
            ->assertSet('statusMessage', 'Reply added.');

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

    public function test_authenticated_user_cannot_send_more_than_configured_consecutive_replies_without_admin_reply(): void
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
            ->assertSee('Please wait for a support reply before sending more messages. The limit is 3 consecutive replies.');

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
}
