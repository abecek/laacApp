<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Account\RecoveryKeyChangeStatus;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\Support\SupportMessageAuthorType;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Domain\Support\SupportTicketEmailDeliveryStatus;
use App\Domain\Support\SupportTicketStatus;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Filament\Resources\SupportTickets\Pages\EditSupportTicket;
use App\Filament\Resources\SupportTickets\Pages\ListSupportTickets;
use App\Filament\Resources\SupportTickets\Pages\ViewSupportTicket;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivityEvent;
use App\Models\Auth\UserRecoveryKeyChangeRequest;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use App\Models\Support\SupportTicketDuplicateLink;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SupportTicketResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_with_permission_can_list_and_view_support_ticket(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ListSupportTickets::class)
            ->assertOk()
            ->assertSee($ticket->subject);

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertOk()
            ->assertSee($ticket->subject)
            ->assertSee('Initial support message body')
            ->assertSeeHtml('laac-admin-resource-link')
            ->assertSeeHtml('href="'.PublicUserResource::getUrl('view', [
                'record' => $ticket->public_user_id,
            ]).'"');

        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::SupportTicketViewed->value,
            'target_type' => 'support_ticket',
            'target_id' => $ticket->getKey(),
        ]);
    }

    public function test_admin_without_support_permission_cannot_access_support_tickets_page(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $role = AdminRole::query()->create([
            'key' => 'support_denied',
            'name' => 'Support denied',
        ]);
        $role->permissions()->sync($this->permissionIds([
            AdminPermissionKey::AdminAccess,
        ]));

        $adminUser = AdminUser::factory()->create();
        $adminUser->roles()->attach($role);

        $this->actingAs($adminUser, 'admin')
            ->get('/admin/support-tickets')
            ->assertForbidden();
    }

    public function test_status_change_records_sanitized_admin_activity_context(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage([
            'contact_email' => 'private-support@example.com',
            'contact_email_hash' => hash('sha256', 'private-support@example.com'),
            'status' => 'open',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(EditSupportTicket::class, ['record' => $ticket->getKey()])
            ->fillForm([
                'category' => 'email_verification',
                'status' => 'closed',
                'priority' => 'high',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $ticket->refresh();

        $this->assertSame('closed', $ticket->getRawOriginal('status'));
        $this->assertSame('email_verification', $ticket->getRawOriginal('category'));
        $this->assertSame('high', $ticket->getRawOriginal('priority'));
        $this->assertNotNull($ticket->closed_at);

        /** @var AdminUserActivityEvent $event */
        $event = AdminUserActivityEvent::query()
            ->where('activity_type', AdminUserActivityType::SupportTicketStatusChanged->value)
            ->latest('id')
            ->firstOrFail();

        /** @var array<string, mixed> $context */
        $context = (array) ($event->context ?? []);

        $this->assertSame($ticket->getKey(), $context['support_ticket_id']);
        $this->assertSame('open', $context['from_status']);
        $this->assertSame('closed', $context['to_status']);
        $this->assertSame('general', $context['from_category']);
        $this->assertSame('email_verification', $context['to_category']);
        $this->assertSame('high', $context['to_priority']);
        $this->assertSame($ticket->getRawOriginal('category'), $context['category']);
        $this->assertArrayNotHasKey('contact_email', $context);
        $this->assertArrayNotHasKey('body', $context);
    }

    public function test_status_change_clears_closed_at_when_reopening_thread_closing_ticket(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        $threadClosingStatuses = [
            SupportTicketStatus::Rejected,
            SupportTicketStatus::Duplicated,
            SupportTicketStatus::Closed,
        ];
        $threadReopeningStatuses = [
            SupportTicketStatus::Open,
            SupportTicketStatus::WaitingAdmin,
            SupportTicketStatus::WaitingUser,
            SupportTicketStatus::Resolved,
        ];

        foreach ($threadClosingStatuses as $status) {
            foreach ($threadReopeningStatuses as $reopeningStatus) {
                $ticket = $this->ticketWithMessage([
                    'status' => $status->value,
                    'closed_at' => now()->subHour(),
                ]);

                Livewire::test(EditSupportTicket::class, ['record' => $ticket->getKey()])
                    ->fillForm([
                        'category' => (string) $ticket->getRawOriginal('category'),
                        'status' => $reopeningStatus->value,
                        'priority' => $ticket->getRawOriginal('priority'),
                    ])
                    ->call('save')
                    ->assertHasNoFormErrors();

                $ticket->refresh();

                $this->assertSame($reopeningStatus, $ticket->status);
                $this->assertNull($ticket->closed_at);
            }
        }
    }

    public function test_support_ticket_list_can_be_filtered_by_priority(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $highPriorityTicket = $this->ticketWithMessage([
            'subject' => 'High priority ticket',
            'priority' => 'high',
        ]);
        $noPriorityTicket = $this->ticketWithMessage([
            'subject' => 'No priority ticket',
            'priority' => null,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ListSupportTickets::class)
            ->filterTable('priority', 'high')
            ->assertCanSeeTableRecords([$highPriorityTicket])
            ->assertCanNotSeeTableRecords([$noPriorityTicket]);

        Livewire::test(ListSupportTickets::class)
            ->filterTable('priority', '__none')
            ->assertCanSeeTableRecords([$noPriorityTicket])
            ->assertCanNotSeeTableRecords([$highPriorityTicket]);
    }

    public function test_support_ticket_list_can_be_filtered_by_multiple_statuses(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $waitingAdminTicket = $this->ticketWithMessage([
            'subject' => 'Waiting admin ticket',
            'status' => SupportTicketStatus::WaitingAdmin->value,
        ]);
        $resolvedTicket = $this->ticketWithMessage([
            'subject' => 'Resolved ticket',
            'status' => SupportTicketStatus::Resolved->value,
        ]);
        $closedTicket = $this->ticketWithMessage([
            'subject' => 'Closed ticket',
            'status' => SupportTicketStatus::Closed->value,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ListSupportTickets::class)
            ->filterTable('status', [SupportTicketStatus::WaitingAdmin->value, SupportTicketStatus::Resolved->value])
            ->assertCanSeeTableRecords([$waitingAdminTicket, $resolvedTicket])
            ->assertCanNotSeeTableRecords([$closedTicket]);
    }

    public function test_support_ticket_list_can_be_filtered_by_public_user_and_contact_email_search(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $matchingUser = User::factory()->create([
            'nickname' => 'QuestHunterAlpha',
        ]);
        $otherUser = User::factory()->create([
            'nickname' => 'OtherNickname',
        ]);

        $matchingTicket = $this->ticketWithMessage([
            'public_user_id' => $matchingUser->getKey(),
            'contact_email' => 'alpha.support@example.com',
            'contact_email_hash' => hash('sha256', 'alpha.support@example.com'),
            'subject' => 'Matching ticket',
        ]);
        $otherTicket = $this->ticketWithMessage([
            'public_user_id' => $otherUser->getKey(),
            'contact_email' => 'beta.support@example.com',
            'contact_email_hash' => hash('sha256', 'beta.support@example.com'),
            'subject' => 'Other ticket',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ListSupportTickets::class)
            ->filterTable('public_user', ['value' => 'Quest'])
            ->assertCanSeeTableRecords([$matchingTicket])
            ->assertCanNotSeeTableRecords([$otherTicket]);

        Livewire::test(ListSupportTickets::class)
            ->filterTable('contact_email', ['value' => 'alpha'])
            ->assertCanSeeTableRecords([$matchingTicket])
            ->assertCanNotSeeTableRecords([$otherTicket]);
    }

    public function test_support_ticket_list_can_be_filtered_by_assigned_admin(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $assignedAdmin = AdminUser::factory()->create([
            'nickname' => 'AssignedFilterAdmin',
        ]);
        $matchingTicket = $this->ticketWithMessage([
            'subject' => 'Assigned ticket',
            'assigned_admin_user_id' => $assignedAdmin->getKey(),
        ]);
        $unassignedTicket = $this->ticketWithMessage([
            'subject' => 'Unassigned ticket',
            'assigned_admin_user_id' => null,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ListSupportTickets::class)
            ->filterTable('assigned_admin_user_id', (string) $assignedAdmin->getKey())
            ->assertCanSeeTableRecords([$matchingTicket])
            ->assertCanNotSeeTableRecords([$unassignedTicket]);

        Livewire::test(ListSupportTickets::class)
            ->filterTable('assigned_admin_user_id', '__none')
            ->assertCanSeeTableRecords([$unassignedTicket])
            ->assertCanNotSeeTableRecords([$matchingTicket]);
    }

    public function test_support_attachment_preview_is_available_only_to_authorized_admins(): void
    {
        Storage::fake('local');
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage();
        $message = SupportTicketMessage::query()->where('support_ticket_id', $ticket->getKey())->firstOrFail();

        $previewContents = $this->tinyPngContents();

        Storage::disk('local')->put('support/attachments/preview.png', $previewContents);

        $attachment = SupportTicketAttachment::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'support_ticket_message_id' => $message->getKey(),
            'uploaded_by_public_user_id' => $ticket->public_user_id,
            'path' => 'support/attachments/preview.png',
            'original_name' => 'preview.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($previewContents),
        ]);

        $this->actingAs($adminUser, 'admin')
            ->get(route('admin.support-attachments.preview', ['attachment' => $attachment->getKey()]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        auth('admin')->logout();

        $this->get(route('admin.support-attachments.preview', ['attachment' => $attachment->getKey()]))
            ->assertRedirect();
    }

    public function test_support_attachment_preview_rejects_spoofed_and_too_large_files(): void
    {
        Storage::fake('local');
        config()->set('support.attachments.preview_max_file_bytes', 131_072);
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage();
        $message = SupportTicketMessage::query()->where('support_ticket_id', $ticket->getKey())->firstOrFail();

        Storage::disk('local')->put('support/attachments/spoof.png', 'not an image');
        Storage::disk('local')->put('support/attachments/huge.png', str_repeat('x', 129 * 1024));

        $spoofedAttachment = SupportTicketAttachment::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'support_ticket_message_id' => $message->getKey(),
            'uploaded_by_public_user_id' => $ticket->public_user_id,
            'path' => 'support/attachments/spoof.png',
            'original_name' => 'spoof.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen('not an image'),
        ]);
        $largeAttachment = SupportTicketAttachment::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'support_ticket_message_id' => $message->getKey(),
            'uploaded_by_public_user_id' => $ticket->public_user_id,
            'path' => 'support/attachments/huge.png',
            'original_name' => 'huge.png',
            'mime_type' => 'image/png',
            'size_bytes' => 129 * 1024,
        ]);

        $this->actingAs($adminUser, 'admin');

        $this->get(route('admin.support-attachments.preview', ['attachment' => $spoofedAttachment->getKey()]))
            ->assertNotFound();
        $this->get(route('admin.support-attachments.preview', ['attachment' => $largeAttachment->getKey()]))
            ->assertNotFound();
    }

    public function test_support_attachment_preview_rejects_retained_files_for_admins(): void
    {
        Storage::fake('local');
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage();
        $message = SupportTicketMessage::query()->where('support_ticket_id', $ticket->getKey())->firstOrFail();

        Storage::disk('local')->put('support/attachments/retained.png', $this->tinyPngContents());

        $attachment = SupportTicketAttachment::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'support_ticket_message_id' => $message->getKey(),
            'uploaded_by_public_user_id' => $ticket->public_user_id,
            'path' => 'support/attachments/retained.png',
            'original_name' => 'retained.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($this->tinyPngContents()),
            'retention_removed_at' => now(),
            'retention_mode' => 'archive',
            'archived_path' => 'support/attachments-archive/retained.png',
        ]);

        $this->actingAs($adminUser, 'admin')
            ->get(route('admin.support-attachments.preview', ['attachment' => $attachment->getKey()]))
            ->assertNotFound();
    }

    public function test_admin_can_reply_assign_and_add_internal_note_from_support_ticket_view(): void
    {
        Notification::fake();

        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $supportAgentRole = AdminRole::query()->create([
            'key' => 'assignable_support_agent',
            'name' => 'Assignable support agent',
        ]);
        $supportAgentRole->permissions()->sync($this->permissionIds([
            AdminPermissionKey::AdminAccess,
            AdminPermissionKey::SupportTicketsView,
        ]));

        $assignedAdmin = AdminUser::factory()->create([
            'nickname' => 'AssignedSupport',
        ]);
        $assignedAdmin->roles()->attach($supportAgentRole);
        $ticket = $this->ticketWithMessage([
            'status' => SupportTicketStatus::WaitingAdmin->value,
            'assigned_admin_user_id' => null,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertActionVisible('reply')
            ->callAction('reply', [
                'body' => 'Please confirm which character name was used.',
                'move_ticket_to_status' => SupportTicketStatus::WaitingUser->value,
            ])
            ->assertActionVisible('addNote')
            ->callAction('addNote', ['body' => 'Internal escalation note.'])
            ->assertActionVisible('assign')
            ->callAction('assign', ['assigned_admin_user_id' => $assignedAdmin->getKey()])
            ->assertOk();

        $ticket->refresh();

        $this->assertSame(SupportTicketStatus::WaitingUser, $ticket->status);
        $this->assertSame($assignedAdmin->getKey(), $ticket->assigned_admin_user_id);
        $this->assertNotNull($ticket->last_admin_reply_at);
        $this->assertNotNull($ticket->last_activity_at);

        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->getKey(),
            'author_admin_user_id' => $adminUser->getKey(),
            'body' => 'Please confirm which character name was used.',
            'is_internal_note' => false,
        ]);
        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->getKey(),
            'author_admin_user_id' => $adminUser->getKey(),
            'body' => 'Internal escalation note.',
            'is_internal_note' => true,
        ]);

        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::SupportTicketAdminReplied->value,
            'target_type' => 'support_ticket',
            'target_id' => $ticket->getKey(),
        ]);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::SupportTicketInternalNoteCreated->value,
            'target_type' => 'support_ticket',
            'target_id' => $ticket->getKey(),
        ]);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::SupportTicketAssigned->value,
            'target_type' => 'support_ticket',
            'target_id' => $ticket->getKey(),
        ]);
    }

    public function test_admin_conversation_footer_exposes_reply_and_internal_note_actions(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage([
            'status' => SupportTicketStatus::WaitingAdmin->value,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertSeeHtml('class="laac-support-footer-actions"')
            ->assertSeeHtml('wire:click="mountAction(\'reply\')"')
            ->assertSeeHtml('wire:click="mountAction(\'addNote\')"')
            ->assertSee('Add Internal Note');
    }

    public function test_admin_can_link_and_unlink_duplicate_support_tickets(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage([
            'subject' => 'Original support ticket',
        ]);
        $duplicateTicket = $this->ticketWithMessage([
            'subject' => 'Duplicate support ticket',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertActionVisible('linkDuplicate')
            ->assertSee('Linked duplicates')
            ->assertSeeHtml('wire:click="mountAction(\'linkDuplicate\')"')
            ->assertSee('Link duplicate')
            ->callAction('linkDuplicate', [
                'duplicate_ticket_id' => $duplicateTicket->getKey(),
            ])
            ->assertHasNoFormErrors()
            ->assertSee($duplicateTicket->reference())
            ->call('unlinkDuplicate', $duplicateTicket->getKey())
            ->assertDontSee($duplicateTicket->reference());

        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::SupportTicketDuplicateLinked->value,
            'target_type' => 'support_ticket',
            'target_id' => $ticket->getKey(),
        ]);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::SupportTicketDuplicateUnlinked->value,
            'target_type' => 'support_ticket',
            'target_id' => $ticket->getKey(),
        ]);
        $this->assertDatabaseMissing('support_ticket_duplicate_links', [
            'support_ticket_id' => min($ticket->getKey(), $duplicateTicket->getKey()),
            'duplicate_support_ticket_id' => max($ticket->getKey(), $duplicateTicket->getKey()),
        ]);

        $this->assertSame(0, SupportTicketDuplicateLink::query()->count());
    }

    public function test_admin_reply_can_move_ticket_to_rejected_status(): void
    {
        Notification::fake();

        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage([
            'status' => SupportTicketStatus::WaitingAdmin->value,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->callAction('reply', [
                'body' => 'Rejected because the report duplicates an existing case.',
                'send_notification_email' => false,
                'move_ticket_to_status' => SupportTicketStatus::Rejected->value,
            ])
            ->assertHasNoFormErrors();

        $ticket->refresh();

        $this->assertSame(SupportTicketStatus::Rejected, $ticket->status);
        $this->assertNotNull($ticket->closed_at);
        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->getKey(),
            'author_admin_user_id' => $adminUser->getKey(),
            'body' => 'Rejected because the report duplicates an existing case.',
        ]);
    }

    public function test_admin_reply_can_keep_existing_ticket_status(): void
    {
        Notification::fake();

        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage([
            'status' => SupportTicketStatus::WaitingAdmin->value,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->callAction('reply', [
                'body' => 'Reply while keeping the current workflow status.',
                'send_notification_email' => false,
                'move_ticket_to_status' => '__keep',
            ])
            ->assertHasNoFormErrors();

        $this->assertSame(SupportTicketStatus::WaitingAdmin, $ticket->refresh()->status);
    }

    public function test_admin_can_skip_reply_email_notification_from_support_ticket_view(): void
    {
        Notification::fake();

        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage([
            'status' => SupportTicketStatus::WaitingAdmin->value,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->callAction('reply', [
                'body' => 'Reply without email notification.',
                'send_notification_email' => false,
                'move_ticket_to_status' => SupportTicketStatus::WaitingUser->value,
            ])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->getKey(),
            'author_admin_user_id' => $adminUser->getKey(),
            'body' => 'Reply without email notification.',
            'email_delivery_status' => SupportTicketEmailDeliveryStatus::EmailSkipped->value,
        ]);
    }

    public function test_admin_can_suspend_public_user_from_support_ticket_view(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->publicUserSuspensionSupportAdmin();
        $ticket = $this->ticketWithMessage([
            'category' => SupportTicketCategoryKey::RecoveryKeyChangeSecurity,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertActionVisible('suspendPublicUser')
            ->callAction('suspendPublicUser', [
                'reason' => 'Unauthorized recovery report review.',
            ])
            ->assertHasNoActionErrors();

        $publicUser = User::query()->findOrFail($ticket->public_user_id);

        $this->assertSame(PublicUserStatus::Suspended->value, $publicUser->getRawOriginal('status'));
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::PublicUserStatusChanged->value,
            'target_type' => 'public_user',
            'target_id' => $publicUser->getKey(),
        ]);
    }

    public function test_support_ticket_suspend_action_requires_dedicated_permission(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->recoveryKeyChangeSupportAdmin();
        $ticket = $this->ticketWithMessage([
            'category' => SupportTicketCategoryKey::RecoveryKeyChangeSecurity,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertActionHidden('suspendPublicUser');
    }

    public function test_support_ticket_suspend_action_is_limited_to_security_report_categories(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->publicUserSuspensionSupportAdmin();
        $generalTicket = $this->ticketWithMessage([
            'category' => SupportTicketCategoryKey::General,
        ]);
        $recoveryEmailTicket = $this->ticketWithMessage([
            'category' => SupportTicketCategoryKey::RecoveryKeyEmailChangeSecurity,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $generalTicket->getKey()])
            ->assertActionHidden('suspendPublicUser');

        Livewire::test(ViewSupportTicket::class, ['record' => $recoveryEmailTicket->getKey()])
            ->assertActionVisible('suspendPublicUser');
    }

    public function test_external_security_reporter_author_is_highlighted_on_support_ticket_view(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage();
        $ticket->messages()->delete();
        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => SupportMessageAuthorType::ExternalSecurityReporter,
            'author_public_user_id' => null,
            'author_admin_user_id' => null,
            'body' => 'External reporter message.',
            'is_internal_note' => false,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertSee('External security reporter')
            ->assertSee('laac-support-message-author-danger', false);
    }

    public function test_admin_can_edit_own_last_reply_within_configured_window(): void
    {
        config()->set('support.public_thread.admin_message_edit_window_seconds', 600);

        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage();
        $reply = SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'admin_user',
            'author_public_user_id' => null,
            'author_admin_user_id' => $adminUser->getKey(),
            'body' => 'Original admin reply',
            'is_internal_note' => false,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertSee('Edit my last reply')
            ->call('startEditingAdminReply', $reply->getKey())
            ->set('editReplyBody', 'Edited admin reply')
            ->call('saveEditingAdminReply')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('support_ticket_messages', [
            'id' => $reply->getKey(),
            'body' => 'Edited admin reply',
        ]);
        $this->assertNotNull($reply->refresh()->edited_at);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::SupportTicketAdminReplyEdited->value,
            'target_type' => 'support_ticket',
            'target_id' => $ticket->getKey(),
        ]);
    }

    public function test_admin_cannot_edit_own_last_reply_after_configured_window_expires(): void
    {
        config()->set('support.public_thread.admin_message_edit_window_seconds', 300);

        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage();
        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'admin_user',
            'author_public_user_id' => null,
            'author_admin_user_id' => $adminUser->getKey(),
            'body' => 'Expired admin reply',
            'is_internal_note' => false,
            'created_at' => now()->subSeconds(301),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertDontSee('Edit my last reply');
    }

    public function test_admin_can_edit_own_latest_reply_even_after_public_user_reply(): void
    {
        config()->set('support.public_thread.admin_message_edit_window_seconds', 600);

        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $publicUser = User::factory()->create();
        $ticket = $this->ticketWithMessage([
            'public_user_id' => $publicUser->getKey(),
            'status' => SupportTicketStatus::WaitingAdmin->value,
        ]);
        $reply = SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'admin_user',
            'author_public_user_id' => null,
            'author_admin_user_id' => $adminUser->getKey(),
            'body' => 'Admin reply before public follow-up',
            'is_internal_note' => false,
        ]);
        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_type' => 'public_user',
            'author_public_user_id' => $publicUser->getKey(),
            'author_admin_user_id' => null,
            'body' => 'Public user follow-up after admin reply',
            'is_internal_note' => false,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertSee('Edit my last reply')
            ->call('startEditingAdminReply', $reply->getKey())
            ->set('editReplyBody', 'Edited admin reply after public follow-up')
            ->call('saveEditingAdminReply')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('support_ticket_messages', [
            'id' => $reply->getKey(),
            'body' => 'Edited admin reply after public follow-up',
        ]);
    }

    public function test_assign_action_lists_only_admins_with_support_ticket_view_permission(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage();

        $supportAgentRole = AdminRole::query()->create([
            'key' => 'support_agent',
            'name' => 'Support agent',
        ]);
        $supportAgentRole->permissions()->sync($this->permissionIds([
            AdminPermissionKey::AdminAccess,
            AdminPermissionKey::SupportTicketsView,
        ]));

        $eligibleAdmin = AdminUser::factory()->create([
            'nickname' => 'EligibleAdmin',
        ]);
        $eligibleAdmin->roles()->attach($supportAgentRole);

        $ineligibleRole = AdminRole::query()->create([
            'key' => 'admin_without_support',
            'name' => 'Admin without support',
        ]);
        $ineligibleRole->permissions()->sync($this->permissionIds([
            AdminPermissionKey::AdminAccess,
        ]));

        $ineligibleAdmin = AdminUser::factory()->create([
            'nickname' => 'IneligibleAdmin',
        ]);
        $ineligibleAdmin->roles()->attach($ineligibleRole);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->callAction('assign', [
                'assigned_admin_user_id' => $eligibleAdmin->getKey(),
            ])
            ->assertHasNoFormErrors();

        $ticket->refresh();

        $this->assertSame($eligibleAdmin->getKey(), $ticket->assigned_admin_user_id);

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertActionVisible('assign')
            ->callAction('assign', [
                'assigned_admin_user_id' => $ineligibleAdmin->getKey(),
            ])
            ->assertHasFormErrors(['assigned_admin_user_id']);

        $ticket->refresh();

        $this->assertSame($eligibleAdmin->getKey(), $ticket->assigned_admin_user_id);
    }

    public function test_recovery_key_security_ticket_can_stop_linked_pending_recovery_key_change(): void
    {
        $this->seed(AdminRoleSeeder::class);
        Notification::fake();

        $adminUser = $this->recoveryKeyChangeSupportAdmin();
        $publicUser = User::factory()->create([
            'recovery_key_hash' => Hash::make('AAAA-BBBB-CCCC-DDDD-EEEE-FFFF'),
            'recovery_key_generated_at' => now()->subDay(),
        ]);
        $ticket = $this->ticketWithMessage([
            'public_user_id' => $publicUser->getKey(),
            'category' => SupportTicketCategoryKey::RecoveryKeyChangeSecurity,
        ]);
        $changeRequest = UserRecoveryKeyChangeRequest::query()->create([
            'user_id' => $publicUser->getKey(),
            'new_recovery_key_hash' => Hash::make('BBBB-CCCC-DDDD-EEEE-FFFF-GGGG'),
            'status' => RecoveryKeyChangeStatus::Pending,
            'requested_at' => now(),
            'activates_at' => now()->addDay(),
            'cancellation_support_ticket_id' => $ticket->getKey(),
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertActionVisible('stopRecoveryKeyChange')
            ->callAction('stopRecoveryKeyChange')
            ->assertHasNoActionErrors();

        $changeRequest->refresh();

        $this->assertSame(RecoveryKeyChangeStatus::Cancelled, $changeRequest->status);
        $this->assertSame($adminUser->getKey(), $changeRequest->cancelled_by_admin_user_id);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::PublicUserRecoveryKeyChangeCancelled->value,
        ]);
    }

    public function test_non_recovery_key_security_ticket_does_not_show_stop_recovery_key_change_action(): void
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage([
            'category' => SupportTicketCategoryKey::General,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($adminUser, 'admin');

        Livewire::test(ViewSupportTicket::class, ['record' => $ticket->getKey()])
            ->assertActionHidden('stopRecoveryKeyChange');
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

    private function recoveryKeyChangeSupportAdmin(): AdminUser
    {
        $role = AdminRole::query()->create([
            'key' => 'recovery_key_change_support',
            'name' => 'Recovery key change support',
        ]);
        $role->permissions()->sync($this->permissionIds([
            AdminPermissionKey::AdminAccess,
            AdminPermissionKey::SupportTicketsView,
            AdminPermissionKey::PublicUsersRecoveryKeyChangesStop,
        ]));

        $adminUser = AdminUser::factory()->create();
        $adminUser->roles()->attach($role);

        return $adminUser;
    }

    private function publicUserSuspensionSupportAdmin(): AdminUser
    {
        $role = AdminRole::query()->create([
            'key' => 'public_user_suspension_support',
            'name' => 'Public user suspension support',
        ]);
        $role->permissions()->sync($this->permissionIds([
            AdminPermissionKey::AdminAccess,
            AdminPermissionKey::SupportTicketsView,
            AdminPermissionKey::PublicUsersStatusSuspend,
        ]));

        $adminUser = AdminUser::factory()->create();
        $adminUser->roles()->attach($role);

        return $adminUser;
    }

    /**
     * @param  array<string, mixed>  $ticketAttributes
     */
    private function ticketWithMessage(array $ticketAttributes = []): SupportTicket
    {
        $user = User::factory()->create();
        $ticket = SupportTicket::factory()->create(array_merge([
            'public_user_id' => $user->getKey(),
            'subject' => 'Support ticket for admin resource',
        ], $ticketAttributes));

        SupportTicketMessage::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'author_public_user_id' => $user->getKey(),
            'body' => 'Initial support message body',
        ]);

        return $ticket;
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

    private function tinyPngContents(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=',
            true,
        );
    }
}
