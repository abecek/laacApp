<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Auth\Listeners\RecordAdminUserLoginEvent;
use App\Domain\Auth\AdminUserActivityType;
use App\Models\AdminUser;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AdminLoginEventTest extends TestCase
{
    use RefreshDatabase;

    private string $adminLogPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminLogPath = storage_path('logs/testing-admin.log');
        config()->set('logging.channels.admin.path', $this->adminLogPath);
        Log::forgetChannel('admin');

        if (file_exists($this->adminLogPath)) {
            unlink($this->adminLogPath);
        }
    }

    protected function tearDown(): void
    {
        Log::forgetChannel('admin');

        if (file_exists($this->adminLogPath)) {
            unlink($this->adminLogPath);
        }

        parent::tearDown();
    }

    public function test_admin_login_event_records_admin_history_and_activity_log(): void
    {
        $adminUser = AdminUser::factory()->create([
            'email' => 'admin-login@example.com',
        ]);

        $this->app->make(RecordAdminUserLoginEvent::class)->handle(new Login('admin', $adminUser, false));

        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $adminUser->getKey(),
            'activity_type' => AdminUserActivityType::LoginSucceeded->value,
            'target_type' => 'admin_user',
            'target_id' => $adminUser->getKey(),
        ]);

        $logContents = (string) file_get_contents($this->adminLogPath);

        $this->assertStringContainsString('admin_user.login_succeeded', $logContents);
        $this->assertStringContainsString('ADMIN_LOGGER[pid:', $logContents);
        $this->assertStringContainsString('adminUserId: '.$adminUser->getKey(), $logContents);
        $this->assertStringNotContainsString('userId:', $logContents);
        $this->assertStringContainsString(hash('sha256', 'admin-login@example.com'), $logContents);
        $this->assertStringNotContainsString('admin-login@example.com', $logContents);
    }

    public function test_public_login_event_is_not_recorded_as_admin_history(): void
    {
        $publicUser = User::factory()->create();

        $this->app->make(RecordAdminUserLoginEvent::class)->handle(new Login('web', $publicUser, false));

        $this->assertDatabaseCount('admin_user_activity_events', 0);
        $this->assertFileDoesNotExist($this->adminLogPath);
    }
}
