<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Auth\AdminUserActivityType;
use App\Models\Auth\AdminUserActivityEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AdminLoginEventRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_prune_admin_login_events_command_deletes_one_configured_batch(): void
    {
        config([
            'accounts.admin_login_history.cleanup_enabled' => true,
            'accounts.admin_login_history.retention_days' => 30,
            'accounts.admin_login_history.cleanup_batch_size' => 2,
        ]);

        $oldestLoginEvent = AdminUserActivityEvent::factory()->create([
            'activity_type' => AdminUserActivityType::LoginSucceeded,
            'created_at' => now()->subDays(45),
        ]);
        $secondOldLoginEvent = AdminUserActivityEvent::factory()->create([
            'activity_type' => AdminUserActivityType::LoginSucceeded,
            'created_at' => now()->subDays(40),
        ]);
        $thirdOldLoginEvent = AdminUserActivityEvent::factory()->create([
            'activity_type' => AdminUserActivityType::LoginSucceeded,
            'created_at' => now()->subDays(35),
        ]);
        $freshLoginEvent = AdminUserActivityEvent::factory()->create([
            'activity_type' => AdminUserActivityType::LoginSucceeded,
            'created_at' => now()->subDays(10),
        ]);
        $oldNonLoginEvent = AdminUserActivityEvent::factory()->create([
            'activity_type' => AdminUserActivityType::AdminUserViewed,
            'created_at' => now()->subDays(45),
        ]);

        Artisan::call('accounts:prune-admin-login-events');

        $this->assertDatabaseMissing('admin_user_activity_events', ['id' => $oldestLoginEvent->getKey()]);
        $this->assertDatabaseMissing('admin_user_activity_events', ['id' => $secondOldLoginEvent->getKey()]);
        $this->assertDatabaseHas('admin_user_activity_events', ['id' => $thirdOldLoginEvent->getKey()]);
        $this->assertDatabaseHas('admin_user_activity_events', ['id' => $freshLoginEvent->getKey()]);
        $this->assertDatabaseHas('admin_user_activity_events', ['id' => $oldNonLoginEvent->getKey()]);
        $this->assertStringContainsString(
            'processed 2 events, deleted 2',
            Artisan::output(),
        );
    }

    public function test_prune_admin_login_events_command_respects_disabled_cleanup(): void
    {
        config()->set('accounts.admin_login_history.cleanup_enabled', false);

        $loginEvent = AdminUserActivityEvent::factory()->create([
            'activity_type' => AdminUserActivityType::LoginSucceeded,
            'created_at' => now()->subYears(2),
        ]);

        Artisan::call('accounts:prune-admin-login-events');

        $this->assertDatabaseHas('admin_user_activity_events', ['id' => $loginEvent->getKey()]);
        $this->assertStringContainsString('cleanup is disabled', Artisan::output());
    }
}
