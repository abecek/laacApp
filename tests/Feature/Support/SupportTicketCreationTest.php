<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Domain\Support\SupportTicketStatus;
use App\Livewire\Public\Support\SupportTicketForm;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SupportTicketCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_create_support_ticket_with_contact_email_and_game_position(): void
    {
        Livewire::test(SupportTicketForm::class)
            ->set('category', 'general')
            ->set('contactEmail', 'guest-support@example.com')
            ->set('subject', 'Cannot finish registration')
            ->set('messageBody', 'I cannot finish my registration and need help with the public form.')
            ->set('gamePositionX', '100')
            ->set('gamePositionY', '200')
            ->set('gamePositionZ', '7')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('ticketReference', 'ST-000001')
            ->assertSet('ticketUrl', null);

        $ticket = SupportTicket::query()->firstOrFail();

        $this->assertNull($ticket->public_user_id);
        $this->assertSame('guest-support@example.com', $ticket->contact_email);
        $this->assertSame(hash('sha256', 'guest-support@example.com'), $ticket->contact_email_hash);
        $this->assertSame(100, $ticket->game_position_x);
        $this->assertSame(200, $ticket->game_position_y);
        $this->assertSame(7, $ticket->game_position_z);
        $this->assertSame(SupportTicketStatus::WaitingAdmin, $ticket->status);
        $this->assertNull($ticket->priority);
        $this->assertNotNull($ticket->last_public_reply_at);
        $this->assertNotNull($ticket->last_activity_at);

        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'guest',
        ]);
        $this->assertDatabaseCount('support_ticket_attachments', 0);
    }

    public function test_authenticated_user_can_create_linked_ticket_with_screenshots(): void
    {
        Storage::fake('local');

        $user = User::factory()->create([
            'email' => 'auth-support@example.com',
        ]);

        $this->actingAs($user);

        $component = Livewire::test(SupportTicketForm::class, ['mode' => 'account'])
            ->set('category', 'account_access')
            ->set('subject', 'My account page fails')
            ->set('messageBody', 'The account page fails to load correctly after I sign in.')
            ->set('attachmentFiles', [
                UploadedFile::fake()->image('first.png'),
                UploadedFile::fake()->image('second.png'),
            ])
            ->call('submit')
            ->assertHasNoErrors();

        $ticket = SupportTicket::query()->firstOrFail();

        $this->assertSame($user->getKey(), $ticket->public_user_id);
        $this->assertSame('auth-support@example.com', $ticket->contact_email);
        $this->assertSame(SupportTicketStatus::WaitingAdmin, $ticket->status);
        $this->assertNull($ticket->priority);
        $this->assertDatabaseCount('support_ticket_attachments', 2);

        $component
            ->assertSet('ticketReference', $ticket->reference())
            ->assertSet('ticketUrl', route('account.support.show', $ticket))
            ->assertSeeHtml('href="'.route('account.support.show', $ticket).'"');

        SupportTicketAttachment::query()->each(function (SupportTicketAttachment $attachment): void {
            Storage::disk('local')->assertExists($attachment->path);
        });
    }

    public function test_guest_cannot_upload_attachments(): void
    {
        Livewire::test(SupportTicketForm::class)
            ->set('category', 'general')
            ->set('contactEmail', 'guest-upload@example.com')
            ->set('subject', 'Guest upload attempt')
            ->set('messageBody', 'This guest should not be allowed to upload screenshots.')
            ->set('attachmentFiles', [
                UploadedFile::fake()->image('guest.png'),
            ])
            ->call('submit')
            ->assertHasErrors(['attachmentFiles']);

        $this->assertDatabaseCount('support_tickets', 0);
    }

    public function test_duplicate_selected_attachments_are_deduplicated_before_submit(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $firstImage = UploadedFile::fake()->create('first.png', 120, 'image/png');
        $secondImage = UploadedFile::fake()->create('second.png', 180, 'image/png');

        $component = Livewire::test(SupportTicketForm::class, ['mode' => 'account'])
            ->set('attachmentFiles', [
                $firstImage,
                $secondImage,
                $firstImage,
                $secondImage,
            ]);

        $this->assertCount(2, $component->get('attachmentFiles'));
    }

    public function test_support_ticket_rate_limit_blocks_second_guest_ticket(): void
    {
        config()->set('support.tickets.rate_limit_max_attempts', 1);
        config()->set('support.tickets.rate_limit_decay_seconds', 900);

        Livewire::test(SupportTicketForm::class)
            ->set('category', 'general')
            ->set('contactEmail', 'limit@example.com')
            ->set('subject', 'First support ticket')
            ->set('messageBody', 'This first support ticket should succeed and consume the limiter.')
            ->call('submit')
            ->assertHasNoErrors();

        Livewire::test(SupportTicketForm::class)
            ->set('category', 'general')
            ->set('contactEmail', 'limit@example.com')
            ->set('subject', 'Second support ticket')
            ->set('messageBody', 'This second support ticket should be blocked by the support limiter.')
            ->call('submit')
            ->assertSet('errorMessage', 'Please wait before creating another support ticket.');

        $this->assertDatabaseCount('support_tickets', 1);
    }
}
