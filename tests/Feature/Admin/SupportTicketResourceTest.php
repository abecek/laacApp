<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Filament\Resources\SupportTickets\Pages\EditSupportTicket;
use App\Filament\Resources\SupportTickets\Pages\ListSupportTickets;
use App\Filament\Resources\SupportTickets\Pages\ViewSupportTicket;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivityEvent;
use App\Models\Support\SupportTicket;
use App\Models\Support\SupportTicketAttachment;
use App\Models\Support\SupportTicketMessage;
use App\Models\User;
use Database\Seeders\AdminRoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertSee('Initial support message body');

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
                'status' => 'closed',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $ticket->refresh();

        $this->assertSame('closed', $ticket->getRawOriginal('status'));

        /** @var AdminUserActivityEvent $event */
        $event = AdminUserActivityEvent::query()
            ->where('activity_type', AdminUserActivityType::SupportTicketStatusChanged->value)
            ->latest('id')
            ->firstOrFail();

        $context = $event->context ?? [];

        $this->assertSame($ticket->getKey(), $context['support_ticket_id'] ?? null);
        $this->assertSame('open', $context['from_status'] ?? null);
        $this->assertSame('closed', $context['to_status'] ?? null);
        $this->assertSame($ticket->getRawOriginal('category'), $context['category'] ?? null);
        $this->assertArrayNotHasKey('contact_email', $context);
        $this->assertArrayNotHasKey('body', $context);
    }

    public function test_support_attachment_preview_is_available_only_to_authorized_admins(): void
    {
        Storage::fake('local');
        $this->seed(AdminRoleSeeder::class);

        $adminUser = $this->superAdmin();
        $ticket = $this->ticketWithMessage();
        $message = SupportTicketMessage::query()->where('support_ticket_id', $ticket->getKey())->firstOrFail();

        Storage::disk('local')->put('support/attachments/preview.png', 'fake-image');

        $attachment = SupportTicketAttachment::factory()->create([
            'support_ticket_id' => $ticket->getKey(),
            'support_ticket_message_id' => $message->getKey(),
            'uploaded_by_public_user_id' => $ticket->public_user_id,
            'path' => 'support/attachments/preview.png',
            'original_name' => 'preview.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen('fake-image'),
        ]);

        $this->actingAs($adminUser, 'admin')
            ->get(route('admin.support-attachments.preview', ['attachment' => $attachment->getKey()]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        auth('admin')->logout();

        $this->get(route('admin.support-attachments.preview', ['attachment' => $attachment->getKey()]))
            ->assertRedirect();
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
}
