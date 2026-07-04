<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Admin\AdminActivityContextSanitizer;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\Auth\AdminUserActivityEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminUserActivityEventTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_context_sanitizer_allows_only_safe_audit_fields(): void
    {
        $context = app(AdminActivityContextSanitizer::class)->sanitize([
            'changed_fields' => ['status'],
            'email' => 'admin@example.com',
            'password' => 'secret',
            'remember_token' => 'token',
            'role_keys' => ['super_admin'],
            'token' => 'raw-token',
            'two_factor_secret' => 'secret',
        ]);

        $this->assertSame([
            'changed_fields' => ['status'],
            'role_keys' => ['super_admin'],
        ], $context);
    }

    public function test_activity_event_records_actor_and_target_as_separate_admin_users(): void
    {
        $actor = AdminUser::factory()->create();
        $target = AdminUser::factory()->create();

        app(RecordAdminUserActivity::class)->recordForAdminUser(
            $actor,
            AdminUserActivityType::AdminUserStatusChanged,
            $target,
            [
                'from_status' => 'active',
                'to_status' => 'disabled',
                'email' => 'target@example.com',
            ],
        );

        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $actor->getKey(),
            'activity_type' => AdminUserActivityType::AdminUserStatusChanged->value,
            'target_type' => 'admin_user',
            'target_id' => $target->getKey(),
        ]);

        $event = AdminUserActivityEvent::query()->firstOrFail();

        $this->assertSame([
            'from_status' => 'active',
            'to_status' => 'disabled',
        ], $event->context);
    }

    public function test_failed_activation_activity_can_be_recorded_without_actor(): void
    {
        $target = AdminUser::factory()->create();

        app(RecordAdminUserActivity::class)->recordForAdminUser(
            null,
            AdminUserActivityType::ActivationFailed,
            $target,
            ['reason' => 'expired_token'],
        );

        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => null,
            'activity_type' => AdminUserActivityType::ActivationFailed->value,
            'target_type' => 'admin_user',
            'target_id' => $target->getKey(),
        ]);
    }
}
