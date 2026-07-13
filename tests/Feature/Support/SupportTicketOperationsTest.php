<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Application\Support\Notifications\GuestSupportTicketStatusChangedNotification;
use App\Application\Support\Notifications\PublicUserSupportTicketStatusChangedNotification;
use App\Domain\Support\SupportTicketStatus;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupportTicketOperationsTest extends TestCase
{
    use RefreshDatabase;

    private string $supportLogPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->supportLogPath = storage_path('logs/testing-support-operations.log');
        config()->set('logging.channels.support_operations.path', $this->supportLogPath);
        Log::forgetChannel('support_operations');

        if (file_exists($this->supportLogPath)) {
            unlink($this->supportLogPath);
        }
    }

    protected function tearDown(): void
    {
        Log::forgetChannel('support_operations');

        if (file_exists($this->supportLogPath)) {
            unlink($this->supportLogPath);
        }

        parent::tearDown();
    }

    public function test_auto_close_resolved_command_closes_one_configured_batch(): void
    {
        Notification::fake();

        config([
            'support.operations.auto_close_resolved.enabled' => true,
            'support.operations.auto_close_resolved.after_seconds' => 3600,
            'support.operations.auto_close_resolved.batch_size' => 1,
        ]);

        $publicUser = User::factory()->create();
        $firstOldTicket = SupportTicket::factory()->create([
            'public_user_id' => $publicUser->getKey(),
            'status' => SupportTicketStatus::Resolved,
            'closed_at' => null,
            'last_activity_at' => now()->subSeconds(3601),
        ]);
        $secondOldTicket = SupportTicket::factory()->create([
            'status' => SupportTicketStatus::Resolved,
            'closed_at' => null,
            'last_activity_at' => now()->subSeconds(3601),
        ]);
        $freshTicket = SupportTicket::factory()->create([
            'status' => SupportTicketStatus::Resolved,
            'closed_at' => null,
            'last_activity_at' => now()->subSeconds(300),
        ]);
        $waitingTicket = SupportTicket::factory()->create([
            'status' => SupportTicketStatus::WaitingAdmin,
            'closed_at' => null,
            'last_activity_at' => now()->subSeconds(7200),
        ]);

        Artisan::call('support:tickets:auto-close-resolved');

        $this->assertSame(SupportTicketStatus::Closed, $firstOldTicket->refresh()->status);
        $this->assertNotNull($firstOldTicket->closed_at);
        $this->assertSame(SupportTicketStatus::Resolved, $secondOldTicket->refresh()->status);
        $this->assertSame(SupportTicketStatus::Resolved, $freshTicket->refresh()->status);
        $this->assertSame(SupportTicketStatus::WaitingAdmin, $waitingTicket->refresh()->status);

        $logContents = (string) file_get_contents($this->supportLogPath);

        $this->assertStringContainsString('support_tickets.auto_close_resolved_ticket_closed', $logContents);
        $this->assertStringContainsString('support_tickets.auto_close_resolved_batch_finished', $logContents);
        $this->assertStringContainsString('SUPPORT_OPERATIONS_LOGGER[pid:', $logContents);

        Notification::assertSentTo($publicUser, PublicUserSupportTicketStatusChangedNotification::class);
    }

    public function test_auto_close_resolved_command_sends_guest_status_changed_notification(): void
    {
        Notification::fake();

        config([
            'support.operations.auto_close_resolved.enabled' => true,
            'support.operations.auto_close_resolved.after_seconds' => 3600,
            'support.operations.auto_close_resolved.batch_size' => 100,
        ]);

        SupportTicket::factory()->create([
            'public_user_id' => null,
            'contact_email' => 'guest-auto-close@example.com',
            'contact_email_hash' => hash('sha256', 'guest-auto-close@example.com'),
            'status' => SupportTicketStatus::Resolved,
            'closed_at' => null,
            'last_activity_at' => now()->subSeconds(3601),
        ]);

        Artisan::call('support:tickets:auto-close-resolved');

        Notification::assertSentOnDemand(GuestSupportTicketStatusChangedNotification::class);
    }

    public function test_attachment_retention_delete_mode_processes_one_configured_batch(): void
    {
        Storage::fake('local');
        config([
            'support.attachments.retention.enabled' => true,
            'support.attachments.retention.after_seconds' => 3600,
            'support.attachments.retention.mode' => 'delete',
            'support.attachments.retention.batch_size' => 1,
        ]);

        $oldAttachment = $this->attachmentForClosedTicket('support/attachments/old.png', now()->subSeconds(3601));
        $freshAttachment = $this->attachmentForClosedTicket('support/attachments/fresh.png', now()->subSeconds(300));

        Storage::disk('local')->put($oldAttachment->path, 'old-image');
        Storage::disk('local')->put($freshAttachment->path, 'fresh-image');

        Artisan::call('support:tickets:apply-attachment-retention');

        $oldAttachment->refresh();
        $freshAttachment->refresh();

        Storage::disk('local')->assertMissing('support/attachments/old.png');
        Storage::disk('local')->assertExists('support/attachments/fresh.png');

        $this->assertNotNull($oldAttachment->retention_removed_at);
        $this->assertSame('delete', $oldAttachment->retention_mode);
        $this->assertNull($oldAttachment->archived_path);
        $this->assertNull($freshAttachment->retention_removed_at);

        $logContents = (string) file_get_contents($this->supportLogPath);

        $this->assertStringContainsString('support_tickets.attachment_retention_applied', $logContents);
        $this->assertStringContainsString('support_tickets.attachment_retention_batch_finished', $logContents);
        $this->assertStringContainsString('SUPPORT_OPERATIONS_LOGGER[pid:', $logContents);
    }

    public function test_attachment_retention_archive_mode_moves_file_and_keeps_metadata(): void
    {
        Storage::fake('local');
        config([
            'support.attachments.retention.enabled' => true,
            'support.attachments.retention.after_seconds' => 3600,
            'support.attachments.retention.mode' => 'archive',
            'support.attachments.retention.batch_size' => 100,
            'support.attachments.retention.archive_directory' => 'support/archive',
        ]);

        $attachment = $this->attachmentForClosedTicket('support/attachments/archive-me.png', now()->subSeconds(3601));

        Storage::disk('local')->put($attachment->path, 'archive-image');

        Artisan::call('support:tickets:apply-attachment-retention');

        $attachment->refresh();

        Storage::disk('local')->assertMissing('support/attachments/archive-me.png');

        $this->assertNotNull($attachment->retention_removed_at);
        $this->assertSame('archive', $attachment->retention_mode);
        $this->assertNotNull($attachment->archived_path);
        Storage::disk('local')->assertExists($attachment->archived_path);
    }

    private function attachmentForClosedTicket(string $path, mixed $closedAt): SupportTicketAttachment
    {
        $user = User::factory()->create();
        $ticket = SupportTicket::factory()->create([
            'public_user_id' => $user->getKey(),
            'status' => SupportTicketStatus::Closed,
            'closed_at' => $closedAt,
            'last_activity_at' => $closedAt,
        ]);
        $message = SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_public_user_id' => $user->getKey(),
        ]);

        return SupportTicketAttachment::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'support_ticket_message_id' => $message->getKey(),
            'uploaded_by_public_user_id' => $user->getKey(),
            'path' => $path,
        ]);
    }
}
