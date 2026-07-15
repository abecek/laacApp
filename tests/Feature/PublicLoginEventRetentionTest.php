<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Auth\UserLoginEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class PublicLoginEventRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_prune_public_login_events_command_deletes_one_configured_batch(): void
    {
        config([
            'accounts.public_login_history.cleanup_enabled' => true,
            'accounts.public_login_history.retention_days' => 30,
            'accounts.public_login_history.cleanup_batch_size' => 2,
        ]);

        $user = User::factory()->create();

        $oldestLoginEvent = UserLoginEvent::factory()->create([
            'user_id' => $user->getKey(),
            'logged_in_at' => now()->subDays(45),
        ]);
        $secondOldLoginEvent = UserLoginEvent::factory()->create([
            'user_id' => $user->getKey(),
            'logged_in_at' => now()->subDays(40),
        ]);
        $thirdOldLoginEvent = UserLoginEvent::factory()->create([
            'user_id' => $user->getKey(),
            'logged_in_at' => now()->subDays(35),
        ]);
        $freshLoginEvent = UserLoginEvent::factory()->create([
            'user_id' => $user->getKey(),
            'logged_in_at' => now()->subDays(10),
        ]);

        Artisan::call('accounts:prune-public-login-events');

        $this->assertDatabaseMissing('users_login_events', ['id' => $oldestLoginEvent->getKey()]);
        $this->assertDatabaseMissing('users_login_events', ['id' => $secondOldLoginEvent->getKey()]);
        $this->assertDatabaseHas('users_login_events', ['id' => $thirdOldLoginEvent->getKey()]);
        $this->assertDatabaseHas('users_login_events', ['id' => $freshLoginEvent->getKey()]);
        $this->assertStringContainsString(
            'processed 2 events, deleted 2',
            Artisan::output(),
        );
    }

    public function test_prune_public_login_events_command_respects_disabled_cleanup(): void
    {
        config()->set('accounts.public_login_history.cleanup_enabled', false);

        $loginEvent = UserLoginEvent::factory()->create([
            'logged_in_at' => now()->subYears(2),
        ]);

        Artisan::call('accounts:prune-public-login-events');

        $this->assertDatabaseHas('users_login_events', ['id' => $loginEvent->getKey()]);
        $this->assertStringContainsString('cleanup is disabled', Artisan::output());
    }
}
