<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Admin\ActivateAdminUser;
use App\Application\Admin\CreateAdminActivationToken;
use App\Application\Admin\InviteAdminUser;
use App\Application\Admin\Notifications\AdminUserActivationNotification;
use App\Application\Admin\ResendAdminActivation;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivationToken;
use App\Models\Auth\AdminUserActivityEvent;
use Database\Seeders\AdminRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminInvitationActivationTest extends TestCase
{
    use RefreshDatabase;

    public function test_inviting_admin_creates_pending_identity_without_assigning_role_immediately(): void
    {
        Notification::fake();

        $actor = $this->superAdmin();
        $adminUser = app(InviteAdminUser::class)->invite(
            input: [
                'nickname' => 'PendingAdmin',
                'email' => 'pending-admin@example.com',
                'password' => 'CorrectHorseBatteryStaple123!',
                'password_confirmation' => 'CorrectHorseBatteryStaple123!',
            ],
            roleKey: AdminRoleKey::SuperAdmin->value,
            actor: $actor,
        );

        $this->assertSame(AdminUserStatus::PendingActivation->value, $adminUser->getRawOriginal('status'));
        $this->assertFalse($adminUser->roles()->exists());
        $this->assertDatabaseHas('admin_user_activation_tokens', [
            'admin_user_id' => $adminUser->getKey(),
            'admin_role_id' => $this->superAdminRole()->getKey(),
            'used_at' => null,
            'revoked_at' => null,
        ]);

        Notification::assertSentTo($adminUser, AdminUserActivationNotification::class);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => $actor->getKey(),
            'activity_type' => AdminUserActivityType::AdminUserCreated->value,
            'target_type' => 'admin_user',
            'target_id' => $adminUser->getKey(),
        ]);
    }

    public function test_activation_assigns_planned_role_and_consumes_token_once(): void
    {
        $adminUser = $this->pendingAdminUser();
        $token = app(CreateAdminActivationToken::class)->create($adminUser, $this->superAdminRole());

        $activatedAdminUser = app(ActivateAdminUser::class)->activate($adminUser, $token->rawToken);

        $this->assertSame(AdminUserStatus::Active->value, $activatedAdminUser->getRawOriginal('status'));
        $this->assertTrue($activatedAdminUser->roles()->whereKey($this->superAdminRole()->getKey())->exists());
        $this->assertNotNull(AdminUserActivationToken::query()->firstOrFail()->used_at);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => null,
            'activity_type' => AdminUserActivityType::ActivationSucceeded->value,
            'target_type' => 'admin_user',
            'target_id' => $activatedAdminUser->getKey(),
        ]);

        $this->expectException(ValidationException::class);

        app(ActivateAdminUser::class)->activate($activatedAdminUser, $token->rawToken);
    }

    public function test_expired_activation_token_does_not_activate_admin_user(): void
    {
        config()->set('admin.activation.token_ttl_hours', 1);

        $adminUser = $this->pendingAdminUser();
        $token = app(CreateAdminActivationToken::class)->create($adminUser, $this->superAdminRole());

        $this->travel(2)->hours();

        try {
            app(ActivateAdminUser::class)->activate($adminUser, $token->rawToken);
            $this->fail('Expired activation tokens must throw a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('token', $exception->errors());
        }

        $adminUser->refresh();

        $this->assertSame(AdminUserStatus::PendingActivation->value, $adminUser->getRawOriginal('status'));
        $this->assertFalse($adminUser->roles()->exists());
        $this->assertDatabaseHas('admin_user_activity_events', [
            'actor_admin_user_id' => null,
            'activity_type' => AdminUserActivityType::ActivationFailed->value,
            'target_type' => 'admin_user',
            'target_id' => $adminUser->getKey(),
        ]);
    }

    public function test_expired_activation_route_redirects_to_login_with_visible_message(): void
    {
        config()->set('admin.activation.token_ttl_hours', 1);

        $adminUser = $this->pendingAdminUser();
        $token = app(CreateAdminActivationToken::class)->create($adminUser, $this->superAdminRole());

        $this->travel(2)->hours();

        $this->followingRedirects()
            ->get('/admin/activate/'.$adminUser->getKey().'/'.$token->rawToken)
            ->assertOk()
            ->assertSee('This admin activation link has expired.');
    }

    public function test_resending_activation_email_revokes_previous_unused_token(): void
    {
        Notification::fake();

        $actor = $this->superAdmin();
        $adminUser = $this->pendingAdminUser();
        $oldToken = app(CreateAdminActivationToken::class)->create($adminUser, $this->superAdminRole());

        app(ResendAdminActivation::class)->resend($adminUser, $actor);

        $this->assertDatabaseCount('admin_user_activation_tokens', 2);
        $this->assertNotNull($oldToken->token->refresh()->revoked_at);
        Notification::assertSentTo($adminUser, AdminUserActivationNotification::class);

        $event = AdminUserActivityEvent::query()
            ->where('activity_type', AdminUserActivityType::AdminUserActivationResent->value)
            ->firstOrFail();

        $this->assertSame($actor->getKey(), $event->actor_admin_user_id);
        $this->assertSame('admin_user', $event->target_type);
        $this->assertSame($adminUser->getKey(), $event->target_id);

        $context = json_decode((string) $event->getRawOriginal('context'), true);

        $this->assertIsArray($context);
        $this->assertSame([AdminRoleKey::SuperAdmin->value], $context['role_keys']);
    }

    public function test_replaced_activation_link_redirects_to_login_with_visible_message(): void
    {
        Notification::fake();

        $actor = $this->superAdmin();
        $adminUser = $this->pendingAdminUser();
        $oldToken = app(CreateAdminActivationToken::class)->create($adminUser, $this->superAdminRole());

        app(ResendAdminActivation::class)->resend($adminUser, $actor);

        $this->followingRedirects()
            ->get('/admin/activate/'.$adminUser->getKey().'/'.$oldToken->rawToken)
            ->assertOk()
            ->assertSee('This admin activation link has been replaced. Please use the latest activation email.');
    }

    public function test_activation_link_uses_current_admin_panel_path_and_rejects_other_paths(): void
    {
        config()->set('admin.panel_path', 'secretAdmin');
        Notification::fake();
        $this->seed(AdminRoleSeeder::class);

        $adminUser = app(InviteAdminUser::class)->invite(
            input: [
                'nickname' => 'SecretPathAdmin',
                'email' => 'secret-path-admin@example.com',
                'password' => 'CorrectHorseBatteryStaple123!',
                'password_confirmation' => 'CorrectHorseBatteryStaple123!',
            ],
            roleKey: AdminRoleKey::SuperAdmin->value,
        );

        Notification::assertSentTo(
            $adminUser,
            AdminUserActivationNotification::class,
            fn (AdminUserActivationNotification $notification): bool => str_contains(
                (string) $notification->toMail($adminUser)->actionUrl,
                '/secretAdmin/activate/'.$adminUser->getKey().'/',
            ),
        );

        $token = app(CreateAdminActivationToken::class)->create($adminUser, $this->superAdminRole());

        $this->get('/admin/activate/'.$adminUser->getKey().'/'.$token->rawToken)
            ->assertNotFound();

        $this->get('/secretAdmin/activate/'.$adminUser->getKey().'/'.$token->rawToken)
            ->assertRedirect('/secretAdmin/login');
    }

    private function superAdmin(array $attributes = []): AdminUser
    {
        $this->seed(AdminRoleSeeder::class);

        $adminUser = AdminUser::factory()->create($attributes);
        $adminUser->roles()->attach($this->superAdminRole());

        return $adminUser;
    }

    private function pendingAdminUser(array $attributes = []): AdminUser
    {
        $this->seed(AdminRoleSeeder::class);

        return AdminUser::factory()->create([
            'status' => AdminUserStatus::PendingActivation,
            'email_verified_at' => null,
            ...$attributes,
        ]);
    }

    private function superAdminRole(): AdminRole
    {
        $this->seed(AdminRoleSeeder::class);

        return AdminRole::query()
            ->where('key', AdminRoleKey::SuperAdmin->value)
            ->firstOrFail();
    }
}
